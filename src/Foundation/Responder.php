<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Stream;
use Orbel\Http\InertBody;
use Orbel\Http\RequestId;
use Orbel\Http\UnsafeBodyException;
use Orbel\Routing\Router;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * The response to a request: the answers of Orbel itself, or the middlewares and the route, then the HTTP rules that
 * every response follows.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Responder
{
    public function __construct(
        private EntryPoints $entryPoints,
        private Pipeline $pipeline,
        private Failures $failures,
    ) {}

    public function respond(ServerRequestInterface $request): ResponseInterface
    {
        $response = $this->inert($request, self::finish($request, $this->answer($request)));

        return $request->getMethod() === 'HEAD' ? $response->withBody(Stream::create('')) : $response;
    }

    /**
     * What Orbel answers itself comes before the middlewares: a load balancer is never throttled.
     */
    private function answer(ServerRequestInterface $request): ResponseInterface
    {
        try {
            return $this->entryPoints->answer($request) ?? $this->pipeline->handle($request);
        } catch (Throwable $error) {
            return $this->failures->answer($error, $request);
        }
    }

    /**
     * The response, or a `500` when a browser could run its body, such as an HTML page of a middleware that loads
     * scripts of another site: the emitter would refuse to send it.
     */
    private function inert(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            InertBody::check($response);
        } catch (UnsafeBodyException $error) {
            return self::finish($request, $this->failures->answer($error, $request));
        }

        return $response;
    }

    /**
     * The response with its request id, `Vary: Accept-Version` on a path without a version, and the HTTP semantics.
     */
    private static function finish(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $id = $request->getAttribute(RequestId::class);
        $response = $response->withHeader(RequestId::HEADER, $id instanceof RequestId ? $id->value : '');

        return HttpSemantics::finish($request, Router::isVersioned($request->getUri()->getPath())
            ? $response
            : $response->withAddedHeader('Vary', 'Accept-Version'));
    }
}
