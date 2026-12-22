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

    private const string JSON = 'Send the body as application/json.';

    private const string JSON_OR_FORM = 'Send the body as application/json, or multipart/form-data with files.';

    private const string NOT_UTF8 = 'Send the query and the fields of a form as UTF-8 text.';

    public function __construct(private ControllerInvoker $invoker) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $match = self::matchOf($request);
        self::requireUtf8($request->getQueryParams());
        $result = $this->invoker->invoke($match, $request, self::input($request, $match->route->rules));

        return $result instanceof ResponseInterface ? $result : self::respond($request, $result);
    }

    private static function matchOf(ServerRequestInterface $request): RouteMatch
    {
        $match = $request->getAttribute(RouteMatch::class);

        return $match instanceof RouteMatch ? $match : throw new LogicException('The request has no matched route.');
    }

    private static function respond(ServerRequestInterface $request, mixed $result): ResponseInterface
    {
        return match (true) {
            $result === null => Json::noContent(),
            $request->getMethod() === 'POST' => self::created($request, $result),
            default => Json::ok($result),
        };
    }

    /**
     * `201 Created`, with the `Location` of the new item when it has an `id`: `POST /v1/users` → `/v1/users/3`.
     */
    private static function created(ServerRequestInterface $request, mixed $result): ResponseInterface
    {
        $response = Json::created($result);
        $id = self::idOf($result);
        $collection = rtrim($request->getUri()->getPath(), '/');

        return $id === null
            ? $response
            : $response->withHeader('Location', $collection . '/' . rawurlencode((string) $id));
    }

    private static function idOf(mixed $result): int|string|null
    {
        return self::scalar(self::fields($result)['id'] ?? null);
    }

    /**
     * The fields of a result: those of a resource or of a row.
     *
     * @return array<array-key, mixed>
     */
    private static function fields(mixed $result): array
    {
        return match (true) {
            $result instanceof Resource => $result->toArray(),
            is_array($result) => $result,
            default => [],
        };
    }

    private static function scalar(mixed $id): int|string|null
    {
        return is_int($id) || is_string($id) ? $id : null;
    }

    /**
     * The query of a read, the body of a write.
     *
     * @param array<string, string> $rules
     *
     * @return array<mixed>
     */
    private static function input(ServerRequestInterface $request, array $rules): array
    {
        return in_array($request->getMethod(), self::BODY_METHODS, true)
            ? self::body($request, $rules)
            : Rule::query($request->getQueryParams(), $rules);
    }

    /**
     * @param array<string, string> $rules
     *
     * @return array<mixed>
     */
    private static function body(ServerRequestInterface $request, array $rules): array
    {
        $files = Rule::takeFiles($rules);

        return $files && str_contains($request->getHeaderLine('Content-Type'), 'multipart/form-data')
            ? self::form($request, $rules)
            : self::json($request, self::expected($files));
    }

    private static function expected(bool $files): string
    {
        return $files ? self::JSON_OR_FORM : self::JSON;
    }

    /**
     * The JSON body, empty when nothing is sent.
     *
     * @return array<mixed>
     *
     * @throws HttpException 415 when the body is not declared as JSON
     */
    private static function json(ServerRequestInterface $request, string $expected): array
    {
        self::refuseForeignType($request, $expected);
        $body = Json::body($request);

        return trim($body) === '' ? [] : self::decoded($request, $body, $expected);
    }

    /**
     * @return array<mixed>
     *
     * @throws HttpException 415 when a body comes with no type
     */
    private static function decoded(ServerRequestInterface $request, string $body, string $expected): array
    {
        return self::declaresType($request) ? Json::decodeBody($body) : throw new HttpException(415, $expected);
    }

    /**
     * A declared type that is not JSON is refused even without a body: a form of another site always declares one.
     *
     * @throws HttpException 415
     */
    private static function refuseForeignType(ServerRequestInterface $request, string $expected): void
    {
        if (self::declaresType($request) && !Json::sentBy($request)) {
            throw new HttpException(415, $expected);
        }
    }

    private static function declaresType(ServerRequestInterface $request): bool
    {
        return trim($request->getHeaderLine('Content-Type')) !== '';
    }

    /**
     * The fields and files of a form, only on a route that takes a file: a web page of another site can post a
     * form without a CORS preflight, so the other routes refuse it.
     *
     * @param array<string, string> $rules
     *
     * @return array<mixed>
     */
    private static function form(ServerRequestInterface $request, array $rules): array
    {
        $form = $request->getParsedBody();
        $sent = static fn(mixed $file): bool => !$file instanceof UploadedFileInterface
            || $file->getError() !== UPLOAD_ERR_NO_FILE;
        $files = array_filter($request->getUploadedFiles(), $sent);

        $input = [...is_array($form) ? $form : [], ...$files];
        self::requireUtf8($input);

        return Rule::query($input, $rules);
    }

    /**
     * Requires every name and text of a query or a form, and of the lists they hold, such as `?tags[]=a`, to be UTF-8.
     *
     * @param array<array-key, mixed> $values
     *
     * @throws HttpException 400 when a name or a value is not UTF-8
     */
    private static function requireUtf8(array $values): void
    {
        if (!self::isUtf8($values)) {
            throw new HttpException(400, self::NOT_UTF8);
        }
    }

    /**
     * Whether every name and text of the values, and of the lists they hold, is UTF-8. `mb_check_encoding()` takes
     * only arrays of scalars, and a parsed body of PSR-7 may hold anything.
     *
     * @param array<array-key, mixed> $values
     */
    private static function isUtf8(array $values): bool
    {
        $texts = [...array_map(strval(...), array_keys($values)), ...array_filter($values, is_string(...))];
        $isUtf8 = static fn(string $text): bool => mb_check_encoding($text, 'UTF-8');

        return array_all($texts, $isUtf8) && array_all(array_filter($values, is_array(...)), self::isUtf8(...));
    }
}
