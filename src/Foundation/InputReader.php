<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Http\HttpException;
use Orbel\Http\JsonBody;
use Orbel\Http\QueryString;
use Orbel\Routing\Endpoint;
use Orbel\Validation\Params;
use Orbel\Validation\ParamsReader;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Reads the params of a route from the request: the query of a `GET` or a `DELETE`, the JSON body of any other method,
 * or its form when the params hold a file.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class InputReader
{
    private ParamsReader $params;

    private int $largestJson;

    public function __construct(private Endpoint $endpoint)
    {
        $this->params = $endpoint->action->params ?? throw new LogicException('The handler names no params.');
        $this->largestJson = $endpoint->route->maxBody ?? JsonBody::MAX_BODY;
    }

    /**
     * @throws HttpException 400, 413, 415 or 422 when the request does not give them
     */
    public function read(ServerRequestInterface $request): Params
    {
        $isForm = $this->params->takesFiles()
            && str_starts_with(strtolower($request->getHeaderLine('Content-Type')), 'multipart/form-data');

        return match (true) {
            $this->endpoint->action->readsQuery() => $this->params->read($this->query($request), true),
            $isForm => $this->params->read($this->form($request), true),
            default => $this->params->read($this->json($request), false),
        };
    }

    /**
     * The fields that the query names: all the values of a list, and the last one of any other field.
     *
     * @return array<string, string|list<string>>
     */
    private function query(ServerRequestInterface $request): array
    {
        $query = new QueryString($request->getUri()->getQuery());
        $values = [];

        foreach ($this->params->fields as $field) {
            $values[$field->name] = $field->isList() ? $query->all($field->name) : $query->last($field->name);
        }

        return array_filter($values, static fn(string|array|null $value): bool => $value !== null);
    }

    /**
     * The fields and the files of a form. A web page of another site can post a form without a CORS preflight: only a
     * route that takes a file reads one.
     *
     * @return array<array-key, mixed>
     *
     * @throws HttpException 413 when the form is larger than the route says, 415 when it is compressed or
     *     in another charset
     */
    private function form(ServerRequestInterface $request): array
    {
        JsonBody::refuseEncoding($request);
        $limit = $this->endpoint->route->maxBody ?? PHP_INT_MAX;

        if ((int) $request->getHeaderLine('Content-Length') > $limit) {
            throw new HttpException(413, sprintf('The request body is larger than %d bytes.', $limit));
        }

        $isSent = static fn(mixed $file): bool => !$file instanceof UploadedFileInterface
            || $file->getError() !== UPLOAD_ERR_NO_FILE;
        $fields = $request->getParsedBody();

        return array_filter($request->getUploadedFiles(), $isSent) + (is_array($fields) ? $fields : []);
    }

    /**
     * The JSON body, empty when nothing is sent. A declared type that is not JSON is refused even without a body: a
     * form of another site always declares one.
     *
     * @return array<array-key, mixed>
     *
     * @throws HttpException 415 when the body is not declared as JSON
     */
    private function json(ServerRequestInterface $request): array
    {
        $isDeclared = $request->getHeaderLine('Content-Type') !== '';
        $body = $isDeclared && !JsonBody::sentBy($request)
            ? throw $this->unsupported()
            : JsonBody::body($request, $this->largestJson);

        return match (true) {
            trim($body) === '' => [],
            $isDeclared => JsonBody::decodeBody($body),
            default => throw $this->unsupported(),
        };
    }

    /**
     * A `PATCH` also names the types that it takes, in `Accept-Patch` (RFC 5789 §2.2).
     */
    private function unsupported(): HttpException
    {
        $detail = $this->params->takesFiles()
            ? 'Send the body as application/json, or multipart/form-data with files.'
            : 'Send the body as application/json.';

        return new HttpException(415, $detail)->withHeaders(
            $this->endpoint->route->method === 'PATCH' ? ['Accept-Patch' => $this->endpoint->mediaTypes()] : [],
        );
    }
}
