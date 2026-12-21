<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use LogicException;
use Orbel\Http\HttpException;
use Orbel\Http\Json;
use Orbel\Http\Resource;
use Orbel\Routing\RouteMatch;
use Orbel\Validation\Rule;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The last handler of the pipeline: reads the input, calls the controller and builds the JSON response: `201` for
 * what a `POST` returns, `200` for any other method, `204` when the controller returns nothing.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RouteHandler implements RequestHandlerInterface
{
    private const array BODY_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(private ControllerInvoker $invoker) {}

    #[Override]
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

        $type = trim($request->getHeaderLine('Content-Type'));
        $files = preg_grep('/(^|\|)(file|image)(\||$)/', $rules) !== [];

        if ($files && str_contains($type, 'multipart/form-data')) {
            return $this->form($request, $rules);
        }

        // A declared type that is not JSON is refused even without a body: a form of another site always declares one.
        if ($type !== '' && !Json::sentBy($request)) {
            throw self::unsupported($files);
        }

        $body = Json::body($request);

        if (trim($body) === '') {
            return [];
        }

        if ($type === '') {
            throw self::unsupported($files);
        }

        return Json::decodeObject($body);
    }

    /**
     * The `415` of a body that is neither JSON nor, on a route that takes a file, a form.
     */
    private static function unsupported(bool $files): HttpException
    {
        return new HttpException(415, $files
            ? 'Send the body as application/json, or multipart/form-data with files.'
            : 'Send the body as application/json.');
    }

    /**
     * The fields and files of a form, only on a route that takes a file: a web page of another site can post a
     * form without a CORS preflight, so the other routes refuse it.
     *
     * @param array<string, string> $rules
     *
     * @return array<mixed>
     */
    private function form(ServerRequestInterface $request, array $rules): array
    {
        $form = $request->getParsedBody();
        $sent = static fn(mixed $file): bool => !$file instanceof UploadedFileInterface
            || $file->getError() !== UPLOAD_ERR_NO_FILE;
        $files = array_filter($request->getUploadedFiles(), $sent);

        return Rule::query([...is_array($form) ? $form : [], ...$files], $rules);
    }
}
