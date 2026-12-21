<?php

declare(strict_types=1);

namespace Orbel\Cors;

use Nyholm\Psr7\Response;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Lets browsers call the API from other origins (CORS). Answers preflight requests itself and adds
 * the CORS headers to every other response, errors included. Register it first: `$app->middleware(Cors::class)`.
 */
final class Cors implements MiddlewareInterface
{
    private const string EXPOSED = 'ETag, Location, Deprecation, Sunset, Retry-After, '
        . 'RateLimit-Limit, RateLimit-Remaining, RateLimit-Reset, X-Request-Id';

    /**
     * @param list<string> $origins allowed origins such as `https://app.example.com`, or `*` for any
     * @param bool $credentials lets the listed origins send the session cookie (`SESSION_COOKIE=true`): the browser
     *                          sends it only with `Access-Control-Allow-Credentials`, never to `*`
     */
    public function __construct(private readonly array $origins = ['*'], private readonly bool $credentials = false) {}

    /** How long a browser may cache the answer to a preflight, in seconds. */
    private int $maxAge = 600;

    /**
     * A copy that lets browsers cache the answer to a preflight for this many seconds (600 by default).
     */
    public function withMaxAge(int $seconds): self
    {
        $copy = clone $this;
        $copy->maxAge = $seconds;

        return $copy;
    }

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $origin = $this->allowedOrigin($request->getHeaderLine('Origin'));

        return match (true) {
            $origin === null => $this->withoutOrigin($handler->handle($request)),
            self::isPreflight($request) => $this->preflight($request, $origin),
            default => $this->withOrigin($handler->handle($request), $origin)
                ->withHeader('Access-Control-Expose-Headers', self::EXPOSED),
        };
    }

    private static function isPreflight(ServerRequestInterface $request): bool
    {
        return $request->getMethod() === 'OPTIONS' && $request->hasHeader('Access-Control-Request-Method');
    }

    /**
     * A shared cache must not serve an answer without CORS headers to an allowed origin.
     */
    private function withoutOrigin(ResponseInterface $response): ResponseInterface
    {
        return in_array('*', $this->origins, true) ? $response : $response->withAddedHeader('Vary', 'Origin');
    }

    private function preflight(ServerRequestInterface $request, string $origin): ResponseInterface
    {
        $response = new Response(204)
            ->withHeader('Access-Control-Allow-Methods', $request->getHeaderLine('Access-Control-Request-Method'))
            ->withHeader('Access-Control-Max-Age', (string) $this->maxAge);
        $headers = $request->getHeaderLine('Access-Control-Request-Headers');

        if ($headers !== '') {
            $response = $response->withHeader('Access-Control-Allow-Headers', $headers);
        }

        return $this->withOrigin($response, $origin);
    }

    private function withOrigin(ResponseInterface $response, string $origin): ResponseInterface
    {
        $response = $response->withHeader('Access-Control-Allow-Origin', $origin);

        if ($origin === '*') {
            return $response;
        }

        $response = $this->credentials ? $response->withHeader('Access-Control-Allow-Credentials', 'true') : $response;

        return $response->withAddedHeader('Vary', 'Origin');
    }

    /**
     * The value of `Access-Control-Allow-Origin`, or null when the request has no allowed origin.
     */
    private function allowedOrigin(string $origin): ?string
    {
        return $origin === '' ? null : $this->listed($origin);
    }

    private function listed(string $origin): ?string
    {
        return match (true) {
            in_array('*', $this->origins, true) => '*',
            in_array($origin, $this->origins, true) => $origin,
            default => null,
        };
    }
}
