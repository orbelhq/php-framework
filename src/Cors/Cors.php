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
final readonly class Cors implements MiddlewareInterface
{
    private const string EXPOSED = 'ETag, Location, Deprecation, Sunset, Retry-After, '
        . 'RateLimit-Limit, RateLimit-Remaining, RateLimit-Reset, X-Request-Id';

    /**
     * @param list<string> $origins allowed origins such as `https://app.example.com`, or `*` for any
     * @param bool $credentials lets the listed origins send the session cookie (`SESSION_COOKIE=true`): the browser
     *                          sends it only with `Access-Control-Allow-Credentials`, never to `*`
     */
    public function __construct(
        private array $origins = ['*'],
        private int $maxAge = 600,
        private bool $credentials = false,
    ) {}

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $origin = $this->allowedOrigin($request->getHeaderLine('Origin'));

        if ($origin === null) {
            $response = $handler->handle($request);

            // A shared cache must not serve this answer, without CORS headers, to an allowed origin.
            return in_array('*', $this->origins, true) ? $response : $response->withAddedHeader('Vary', 'Origin');
        }

        if ($request->getMethod() === 'OPTIONS' && $request->hasHeader('Access-Control-Request-Method')) {
            return $this->preflight($request, $origin);
        }

        return $this->withOrigin($handler->handle($request), $origin)
            ->withHeader('Access-Control-Expose-Headers', self::EXPOSED);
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
        if ($origin === '') {
            return null;
        }

        if (in_array('*', $this->origins, true)) {
            return '*';
        }

        return in_array($origin, $this->origins, true) ? $origin : null;
    }
}
