<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Stream;
use Orbel\Http\ETag;
use Orbel\Session\Sessions;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Finishes every response by the HTTP rules: default `Cache-Control` (RFC 9111), security headers for JSON,
 * an `ETag` and `304 Not Modified` on `GET` and `HEAD` (RFC 9110 §13), and gzip by `Accept-Encoding` (§12.5.3).
 * A header the response already has is kept.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class HttpSemantics
{
    private const int MIN_GZIP_BYTES = 1024;

    private const array SECURITY_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
        'Referrer-Policy' => 'no-referrer',
    ];

    private const string COMPRESSIBLE = '#^(application/([a-z0-9.-]+\+)?json|text/)#i';

    /** Representation headers a `304` drops with its body (RFC 9110 §15.4.5); it keeps `ETag` and `Cache-Control`. */
    private const array NOT_MODIFIED_DROPS = ['Content-Type', 'Content-Length', 'Content-Language'];

    /**
     * A `304` when the client has the response already, or else the response, gzipped when that shortens it.
     */
    public static function finish(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $response = self::tagged($request, self::defaults($request, $response));
        $isGzipped = self::isGzipped($request, $response);

        return match (true) {
            self::isKnown($request, $response) => self::notModified($isGzipped ? self::gzipTag($response) : $response),
            $isGzipped => self::gzip($response),
            default => $response,
        };
    }

    private static function defaults(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $response = $response->hasHeader('Cache-Control')
            ? $response
            : $response->withHeader('Cache-Control', self::cacheControl($request, $response));

        return self::secured(self::isCompressible($response)
            ? $response->withAddedHeader('Vary', 'Accept-Encoding')
            : $response);
    }

    /**
     * Only the `200` to a `GET` or a `HEAD` has a tag of its own, that the client can send back.
     */
    private static function tagged(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return self::isRead($request, $response) ? $response->withHeader('ETag', ETag::of($response)) : $response;
    }

    private static function isRead(ServerRequestInterface $request, ResponseInterface $response): bool
    {
        return in_array($request->getMethod(), ['GET', 'HEAD'], true) && $response->getStatusCode() === 200;
    }

    /**
     * Whether `If-None-Match` names the response.
     */
    private static function isKnown(ServerRequestInterface $request, ResponseInterface $response): bool
    {
        return self::isRead($request, $response)
            && ETag::noneMatch($request->getHeaderLine('If-None-Match'), $response->getHeaderLine('ETag'));
    }

    /**
     * Whether `Accept-Encoding` takes gzip, and the text is long enough for it to save something.
     */
    private static function isGzipped(ServerRequestInterface $request, ResponseInterface $response): bool
    {
        return self::isCompressible($response)
            && $response->getBody()->getSize() >= self::MIN_GZIP_BYTES
            && self::acceptsGzip($request->getHeaderLine('Accept-Encoding'));
    }

    /**
     * The response with the security headers it does not have.
     */
    public static function secured(ResponseInterface $response): ResponseInterface
    {
        $missing = array_filter(
            self::SECURITY_HEADERS,
            static fn(string $name): bool => !$response->hasHeader($name),
            ARRAY_FILTER_USE_KEY,
        );

        foreach ($missing as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }

    /**
     * `no-store` for a `401` and for a response that sets a cookie, such as the token of a new session;
     * `private, no-cache` for a signed-in request, which a shared cache must not keep; `no-cache` otherwise: a client
     * may keep the response but checks it with its `ETag` before using it.
     */
    private static function cacheControl(ServerRequestInterface $request, ResponseInterface $response): string
    {
        return $response->getStatusCode() === 401 || $response->hasHeader('Set-Cookie')
            ? 'no-store'
            : self::revalidation($request);
    }

    private static function revalidation(ServerRequestInterface $request): string
    {
        return self::scope($request) . 'no-cache';
    }

    /**
     * The `200` of a route that says how long its client keeps it, unless its handler said it, or gave a secret.
     */
    public static function kept(
        ServerRequestInterface $request,
        ResponseInterface $response,
        int $seconds,
    ): ResponseInterface {
        $isKept = $response->getStatusCode() === 200
            && !$response->hasHeader('Cache-Control')
            && !$response->hasHeader('Set-Cookie');

        return $isKept
            ? $response->withHeader('Cache-Control', sprintf('%smax-age=%d', self::scope($request), $seconds))
            : $response;
    }

    /**
     * No shared cache keeps the answer to a request that says who sends it.
     */
    private static function scope(ServerRequestInterface $request): string
    {
        return $request->hasHeader('Authorization') || isset($request->getCookieParams()[Sessions::COOKIE])
            ? 'private, '
            : '';
    }

    /**
     * Whether the representation is a text that gzip shortens. Its `Vary` never depends on its length, which changes.
     */
    private static function isCompressible(ResponseInterface $response): bool
    {
        return !$response->hasHeader('Content-Encoding')
            && preg_match(self::COMPRESSIBLE, $response->getHeaderLine('Content-Type')) === 1;
    }

    /**
     * Whether `Accept-Encoding` takes gzip with a weight above zero: `gzip`, or `*` when gzip is not listed.
     */
    private static function acceptsGzip(string $header): bool
    {
        $weights = array_merge(...array_map(self::weight(...), explode(',', strtolower($header))));

        return ($weights['gzip'] ?? self::fallbackWeight($weights)) > 0;
    }

    /**
     * The weight of `x-gzip`, else of `*`, else zero.
     *
     * @param array<string, float> $weights
     */
    private static function fallbackWeight(array $weights): float
    {
        return $weights['x-gzip'] ?? $weights['*'] ?? 0.0;
    }

    /**
     * The coding of one entry of `Accept-Encoding` and its weight, `1` when it has no `q`.
     *
     * @return array<string, float>
     */
    private static function weight(string $coding): array
    {
        return preg_match('/^\s*([a-z*-]+)\s*(;\s*q=([0-9.]+))?/', $coding, $part) === 1
            ? [$part[1] => isset($part[3]) ? (float) $part[3] : 1.0]
            : [];
    }

    private static function notModified(ResponseInterface $response): ResponseInterface
    {
        $response = $response->withStatus(304)->withBody(Stream::create(''));

        foreach (self::NOT_MODIFIED_DROPS as $name) {
            $response = $response->withoutHeader($name);
        }

        return $response;
    }

    private static function gzip(ResponseInterface $response): ResponseInterface
    {
        $body = gzencode((string) $response->getBody());
        assert($body !== false, 'zlib compresses any string at the default level, unless it runs out of memory.');

        return self::gzipTag($response)
            ->withBody(Stream::create($body))
            ->withHeader('Content-Encoding', 'gzip')
            ->withoutHeader('Content-Length');
    }

    /**
     * The response with the tag of its gzipped body, when it has one.
     */
    private static function gzipTag(ResponseInterface $response): ResponseInterface
    {
        $tag = $response->getHeaderLine('ETag');

        return $tag === '' ? $response : $response->withHeader('ETag', ETag::gzip($tag));
    }
}
