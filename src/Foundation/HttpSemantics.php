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

    private const string COMPRESSIBLE = '#^(application/([a-z0-9.-]+\+)?json|text/)#i';

    /** Representation headers a `304` drops with its body (RFC 9110 §15.4.5); it keeps `ETag` and `Cache-Control`. */
    private const array NOT_MODIFIED_DROPS = ['Content-Type', 'Content-Length', 'Content-Language'];

    public static function finish(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $response = self::defaults($request, $response);
        $gzip = self::compressible($response);

        if ($gzip) {
            $response = $response->withAddedHeader('Vary', 'Accept-Encoding');
            $gzip = self::acceptsGzip($request->getHeaderLine('Accept-Encoding'));
        }

        if (in_array($request->getMethod(), ['GET', 'HEAD'], true) && $response->getStatusCode() === 200) {
            $tag = ETag::of($response);
            $response = $response->withHeader('ETag', $gzip ? ETag::gzip($tag) : $tag);

            if (ETag::noneMatch($request->getHeaderLine('If-None-Match'), $tag)) {
                return self::notModified($response);
            }
        }

        return $gzip ? self::gzip($response) : $response;
    }

    private static function defaults(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $defaults = [
            'Cache-Control' => self::cacheControl($request, $response),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
            'Referrer-Policy' => 'no-referrer',
        ];

        foreach ($defaults as $name => $value) {
            if (!$response->hasHeader($name)) {
                $response = $response->withHeader($name, $value);
            }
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
        if ($response->getStatusCode() === 401 || $response->hasHeader('Set-Cookie')) {
            return 'no-store';
        }

        $cookies = $request->getCookieParams();
        $signedIn = $request->hasHeader('Authorization')
            || isset($cookies[Sessions::COOKIE]);

        return $signedIn ? 'private, no-cache' : 'no-cache';
    }

    private static function compressible(ResponseInterface $response): bool
    {
        return !$response->hasHeader('Content-Encoding')
            && $response->getBody()->getSize() >= self::MIN_GZIP_BYTES
            && preg_match(self::COMPRESSIBLE, $response->getHeaderLine('Content-Type')) === 1
            && function_exists('gzencode');
    }

    /**
     * Whether `Accept-Encoding` takes gzip with a weight above zero: `gzip`, or `*` when gzip is not listed.
     */
    private static function acceptsGzip(string $header): bool
    {
        $weights = [];

        foreach (explode(',', strtolower($header)) as $coding) {
            if (preg_match('/^\s*([a-z*-]+)\s*(;\s*q=([0-9.]+))?/', $coding, $part) === 1) {
                $weights[$part[1]] = isset($part[3]) ? (float) $part[3] : 1.0;
            }
        }

        return ($weights['gzip'] ?? $weights['x-gzip'] ?? $weights['*'] ?? 0.0) > 0;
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
        $body = gzencode((string) $response->getBody(), 6);

        if ($body === false) {
            return $response;
        }

        return $response->withBody(Stream::create($body))
            ->withHeader('Content-Encoding', 'gzip')
            ->withoutHeader('Content-Length');
    }
}
