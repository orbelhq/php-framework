<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Http\HttpException;
use Orbel\Http\Json;
use Orbel\Http\Resource;
use Orbel\Routing\RouteMatch;
use Orbel\Validation\Rule;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The last handler of the pipeline: reads the input, calls the controller and builds the JSON response: `201` for
 * what a `POST` returns, `200` for any other method, `204` when the controller returns nothing.
 */
final readonly class RouteHandler implements RequestHandlerInterface
{
    private const BODY_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * `application/json` or a `+json` type. A looser match would accept `text/plain; json`, which a web page of
     * another site can send without a CORS preflight.
     */
    private const JSON = '#^application/([\w.-]+\+)?json\s*(;|\z)#i';

    public function __construct(private ControllerInvoker $invoker) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $match = $request->getAttribute(RouteMatch::class);

        if (!$match instanceof RouteMatch) {
            throw new LogicException('The request has no matched route.');
        }

        $result = $this->invoker->invoke($match, $request, $this->input($request, $match->route->getRules()));

        return match (true) {
            $result instanceof ResponseInterface => $result,
            $result === null => Json::noContent(),
            $request->getMethod() === 'POST' => $this->created($request, $result),
            default => Json::ok($result),
        };
    }

    /**
     * `201 Created`, with the `Location` of the new item when it has an `id`: `POST /v1/users` → `/v1/users/3`.
     */
    private function created(ServerRequestInterface $request, mixed $result): ResponseInterface
    {
        $response = Json::created($result);
        $id = $result instanceof Resource ? $result->toArray()['id'] ?? null : null;

        if (!is_int($id) && !is_string($id)) {
            return $response;
        }

        return $response->withHeader('Location', rtrim($request->getUri()->getPath(), '/') . '/' . $id);
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<mixed>
     */
    private function input(ServerRequestInterface $request, array $rules): array
    {
        if (!in_array($request->getMethod(), self::BODY_METHODS, true)) {
            return Rule::query($request->getQueryParams(), $rules);
        }

        if (str_contains($request->getHeaderLine('Content-Type'), 'multipart/form-data')) {
            $form = $request->getParsedBody();

            $sent = static fn(mixed $file): bool => !$file instanceof UploadedFileInterface
                || $file->getError() !== UPLOAD_ERR_NO_FILE;
            $files = array_filter($request->getUploadedFiles(), $sent);

            return Rule::query([...is_array($form) ? $form : [], ...$files], $rules);
        }

        $body = Json::body($request);

        if (trim($body) === '') {
            return [];
        }

        if (preg_match(self::JSON, trim($request->getHeaderLine('Content-Type'))) !== 1) {
            throw new HttpException(415, 'Send the body as application/json, or multipart/form-data with files.');
        }

        return Json::decode($body);
    }
}
