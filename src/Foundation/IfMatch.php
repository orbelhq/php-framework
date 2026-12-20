<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Stream;
use Orbel\Http\ETag;
use Orbel\Http\HttpException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Answers `412` when a write carries an `If-Match` that the current representation does not match (RFC 9110
 * §13.1.1), which prevents lost updates. The current representation is the `GET` of the same path, with the same
 * headers; a path without one never matches. Runs after the route middleware, so a `401` stays a `401`. The `GET`
 * runs as a `GET` request would, with its own middleware and input: its `401`, `403` or `422` is the answer, so that
 * `If-Match` never shows what the `GET` route keeps from the client.
 */
final readonly class IfMatch implements MiddlewareInterface
{
    private const WRITES = ['PUT', 'PATCH', 'DELETE'];

    /**
     * The answers of the `GET` route that are given as they are: the client may not read it, or asked it wrongly.
     */
    private const REFUSALS = [401, 403, 422];

    /**
     * One message whether the resource changed or does not exist: a `412` never tells which.
     */
    private const CHANGED = 'If-Match does not match the current resource: '
        . 'read it again, then send its new ETag in If-Match.';

    public function __construct(private RequestHandlerInterface $routes) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $header = $request->getHeaderLine('If-Match');

        if ($header === '' || !in_array($request->getMethod(), self::WRITES, true)) {
            return $handler->handle($request);
        }

        $read = $request->withMethod('GET')->withoutHeader('If-Match')->withBody(Stream::create(''))
            ->withParsedBody(null)->withUploadedFiles([]);
        $current = $this->routes->handle($read);

        if (in_array($current->getStatusCode(), self::REFUSALS, true)) {
            return $current;
        }

        if ($current->getStatusCode() !== 200 || !ETag::match($header, ETag::of($current))) {
            throw new HttpException(412, self::CHANGED);
        }

        return $handler->handle($request);
    }
}
