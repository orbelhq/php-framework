<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Stream;
use Orbel\Http\ETag;
use Orbel\Http\HttpException;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Answers `412` when a write carries an `If-Match` that the current representation does not match (RFC 9110
 * §13.1.1), so a write based on a representation read before a change is refused, or an `If-None-Match` that it
 * matches, such as `*` on a resource that exists (§13.1.2). The check and the write are two steps, with no lock: two
 * writes that overlap in time can both pass the check. Only a condition in the storage write itself, such as a
 * version compared in the same statement, refuses the second. The current representation is the `GET` of the same
 * path, with the same headers; a path without one never matches. Runs after the route middleware, so a `401` stays
 * a `401`. The `GET` runs as a `GET` request would, with its own middleware and input: its `401`, `403` or `422` is
 * the answer, so that `If-Match` never shows what the `GET` route keeps from the client.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class IfMatch implements MiddlewareInterface
{
    private const array WRITES = ['PUT', 'PATCH', 'DELETE'];

    /**
     * The answers of the `GET` route that are given as they are: the client may not read it, or asked it wrongly.
     */
    private const array REFUSALS = [401, 403, 422];

    /**
     * One message whether the resource changed or does not exist: a `412` never tells which.
     */
    private const string CHANGED = 'If-Match does not match the current resource: '
        . 'read it again, then send its new ETag in If-Match.';

    private const string EXISTS = 'If-None-Match matches the current resource: it was not changed.';

    public function __construct(private RequestHandlerInterface $routes) {}

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return self::isConditionalWrite($request)
            ? $this->conditional($request, $handler)
            : $handler->handle($request);
    }

    private static function isConditionalWrite(ServerRequestInterface $request): bool
    {
        return $request->getHeaderLine('If-Match') . $request->getHeaderLine('If-None-Match') !== ''
            && in_array($request->getMethod(), self::WRITES, true);
    }

    /**
     * The refusal of the `GET` route, or the write once its preconditions hold.
     *
     * @throws HttpException 412 when a precondition is false
     */
    private function conditional(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $current = $this->routes->handle(self::read($request));

        if (in_array($current->getStatusCode(), self::REFUSALS, true)) {
            return $current;
        }

        self::assertPreconditions($request, $current->getStatusCode() === 200 ? ETag::of($current) : null);

        return $handler->handle($request);
    }

    /**
     * The `GET` of the same path, with the same headers but no condition and no body.
     */
    private static function read(ServerRequestInterface $request): ServerRequestInterface
    {
        return $request->withMethod('GET')->withoutHeader('If-Match')->withoutHeader('If-None-Match')
            ->withBody(Stream::create(''))->withParsedBody(null)->withUploadedFiles([]);
    }

    /**
     * @param string|null $tag the ETag of the current representation, null when there is none
     *
     * @throws HttpException 412 when a precondition is false
     */
    private static function assertPreconditions(ServerRequestInterface $request, ?string $tag): void
    {
        self::assertMatch($request->getHeaderLine('If-Match'), $tag);
        self::assertNoneMatch($request->getHeaderLine('If-None-Match'), $tag);
    }

    /**
     * @throws HttpException 412 when the resource changed or does not exist
     */
    private static function assertMatch(string $ifMatch, ?string $tag): void
    {
        if ($ifMatch !== '' && !self::matches($ifMatch, $tag)) {
            throw new HttpException(412, self::CHANGED);
        }
    }

    /**
     * @throws HttpException 412 when the resource is still the one named
     */
    private static function assertNoneMatch(string $ifNoneMatch, ?string $tag): void
    {
        if ($ifNoneMatch !== '' && self::matchesNone($ifNoneMatch, $tag)) {
            throw new HttpException(412, self::EXISTS);
        }
    }

    private static function matches(string $ifMatch, ?string $tag): bool
    {
        return $tag !== null && ETag::match($ifMatch, $tag);
    }

    private static function matchesNone(string $ifNoneMatch, ?string $tag): bool
    {
        return $tag !== null && ETag::noneMatch($ifNoneMatch, $tag);
    }
}
