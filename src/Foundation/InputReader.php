<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Http\HttpException;
use Orbel\Http\JsonBody;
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
            $this->endpoint->action->readsQuery() => $this->params->read(self::query($request), true),
            $isForm => $this->params->read($this->form($request), true),
            default => $this->params->read($this->json($request), false),
        };
    }

    /**
     * The values of the query. `?name=` is not a value, unlike in a body: the empty field of a filter filters nothing.
     *
     * @return array<array-key, mixed>
     */
    private static function query(ServerRequestInterface $request): array
    {
        return array_filter($request->getQueryParams(), static fn(mixed $value): bool => $value !== '');
    }

    /**
     * The fields and the files of a form. A web page of another site can post a form without a CORS preflight: only a
     * route that takes a file reads one.
     *
     * @return array<array-key, mixed>
     *
     * @throws HttpException 413 when the form is larger than the route says, 415 when it is compressed
     */
    private function form(ServerRequestInterface $request): array
    {
        JsonBody::refuseCoding($request);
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
        [$types, $detail] = $this->params->takesFiles()
            ? [
                'application/json, multipart/form-data',
                'Send the body as application/json, or multipart/form-data with files.',
            ]
            : ['application/json', 'Send the body as application/json.'];

        return new HttpException(415, $detail)
            ->headers($this->endpoint->route->method === 'PATCH' ? ['Accept-Patch' => $types] : []);
    }
}
