<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Nyholm\Psr7\Stream;
use Orbel\Http\InertBody;
use Orbel\Http\RequestId;
use Orbel\Http\RequestLog;
use Orbel\Http\TraceId;
use Orbel\Http\UnsafeBodyException;
use Orbel\Log\Logger;
use Orbel\Routing\Router;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The life of a request: its id, the answers of Orbel itself, the middlewares and the route, then the HTTP rules that
 * every response follows.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Dispatcher
{
    /** @var list<class-string<MiddlewareInterface>|MiddlewareInterface> */
    private array $middlewares = [];

    private ?Pipeline $pipeline = null;

    private readonly EntryPoints $entryPoints;

    private readonly Failures $failures;

    /** The level of the line that each request writes: `debug`, which the log of a server leaves out. */
    private readonly string $accessLevel;

    public function __construct(private readonly Application $app)
    {
        $this->entryPoints = new EntryPoints($app);
        $this->failures = new Failures($app);
        $this->accessLevel = Logger::level($app->env->get('ACCESS_LOG_LEVEL', 'debug'));
    }

    /**
     * @param class-string<MiddlewareInterface>|MiddlewareInterface ...$middlewares
     */
    public function use(string|MiddlewareInterface ...$middlewares): void
    {
        $this->middlewares = [...$this->middlewares, ...array_values($middlewares)];
        $this->pipeline = null;
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $request = $request
            ->withAttribute(RequestId::class, RequestId::from($request))
            ->withAttribute(TraceId::class, TraceId::from($request));
        $logger = $this->app->container->make(LoggerInterface::class);
        $lines = $logger instanceof Logger ? $logger : null;
        $lines?->request(RequestLog::context($request));

        try {
            return $this->answer($request);
        } finally {
            $lines?->request([]);
        }
    }

    private function answer(ServerRequestInterface $request): ResponseInterface
    {
        $start = hrtime(true);
        $response = $this->inert($request, self::finish($request, $this->dispatch($request)));

        if ($request->getMethod() === 'HEAD') {
            $response = $response->withBody(Stream::create(''));
        }

        $log = new RequestLog($this->app->container->make(LoggerInterface::class), $this->accessLevel);
        $log->write($request, $response, (hrtime(true) - $start) / 1e6);

        return $response;
    }

    /**
     * What Orbel answers itself, before the middlewares: a load balancer is never throttled. Then the routes, where a
     * warning or a notice of PHP is an error of the request.
     */
    private function dispatch(ServerRequestInterface $request): ResponseInterface
    {
        $errors = new PhpErrors(fn(): LoggerInterface => $this->app->container->make(LoggerInterface::class));

        try {
            return $this->entryPoints->answer($request)
                ?? $errors->during(fn(): ResponseInterface => $this->pipeline()->handle($request));
        } catch (Throwable $error) {
            return $this->failures->answer($error, $request);
        }
    }

    /**
     * The middlewares of the API around its routes, built with the first request: `bootstrap/` has then declared
     * them all.
     */
    private function pipeline(): Pipeline
    {
        return $this->pipeline ??= Pipeline::of(
            $this->app->container,
            $this->middlewares,
            new McpEndpoint($this->app, new RouteHandler($this->app, $this->failures)),
        );
    }

    /**
     * The response, or a `500` when a browser could run its body, such as an HTML page of a middleware that loads
     * scripts of another site: the emitter would refuse to send it.
     */
    private function inert(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            new InertBody($response);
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
