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
 * headers; a path without one never matches. Runs after the route middleware, so a `401` stays a `401`.
 */
final readonly class IfMatch implements MiddlewareInterface
{
    private const WRITES = ['PUT', 'PATCH', 'DELETE'];

    private const CHANGED = 'The resource changed since its ETag was read: '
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

        if ($current->getStatusCode() !== 200) {
            throw new HttpException(412, 'The resource of If-Match does not exist.');
        }

        if (!ETag::match($header, ETag::of($current))) {
            throw new HttpException(412, self::CHANGED);
        }

        return $handler->handle($request);
    }
}
