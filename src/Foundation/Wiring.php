<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use Orbel\Cache\Cache;
use Orbel\Container\Container;
use Orbel\Database\Database;
use Orbel\Idempotency\Keys;
use Orbel\Log\RequestLog;
use Orbel\Log\RequestLogger;
use Orbel\Routing\Endpoint;
use Orbel\Session\RequireSession;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Builds what answers the requests, once `bootstrap/` has set the services and declared the routes: each object gets
 * what it uses, and none asks the container during a request.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Wiring
{
    private Container $container;

    public function __construct(private Application $app)
    {
        $this->container = $app->container;
    }

    public function dispatcher(): Dispatcher
    {
        $logger = $this->logger();
        $failures = new Failures($logger, $this->app->problems, $this->app->isDebug);
        $errors = new PhpErrors(static fn(): LoggerInterface => $logger);
        $build = fn(): Pipeline => $errors->during(fn(): Pipeline => $this->pipeline($errors, $failures));
        // Built by the first request of a route: a middleware that cannot be built never stops `/health`.
        $pipeline = new ReflectionClass(Pipeline::class)->newLazyProxy($build);
        $responder = new Responder($this->entryPoints(), $pipeline, $failures);

        return new Dispatcher($logger, $this->container->make(RequestLog::class), $responder);
    }

    /**
     * The logger of the project, or that of Orbel, whose lines carry the ids of the request for every class that asks
     * the container for it from then on.
     */
    public function logger(): RequestLogger
    {
        $logger = RequestLogger::around($this->container->make(LoggerInterface::class));
        $this->container->instance(LoggerInterface::class, $logger);

        return $logger;
    }

    public function documentation(): ApiDocs
    {
        return new ApiDocs($this->app->router, $this->identity());
    }

    /**
     * How the OpenAPI document and the server of the tools name the API.
     *
     * @return array{name: string, version: string}
     */
    private function identity(): array
    {
        return [
            'name' => $this->app->env->get('APP_NAME', 'Orbel API'),
            'version' => $this->app->env->get('APP_VERSION', '1.0.0'),
        ];
    }

    public function pruner(): Pruner
    {
        return new Pruner($this->container->make(Cache::class), $this->keys());
    }

    /**
     * The keys of the clients, or null when no route is `idempotent()`.
     */
    public function keys(): ?Keys
    {
        $isIdempotent = static fn(Endpoint $endpoint): bool => $endpoint->route->isIdempotent;

        return array_any($this->app->router->endpoints, $isIdempotent) ? $this->lazy(Keys::class) : null;
    }

    /**
     * A service that the container builds at its first use: one that fails, such as the client of a server that is
     * down, then fails what needs it, and nothing else.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function lazy(string $class): object
    {
        return new ReflectionClass($class)->newLazyProxy(fn(): object => $this->container->make($class));
    }

    private function entryPoints(): EntryPoints
    {
        $hosts = $this->container->make(Hosts::class);
        $check = fn(Closure $check): Closure => fn(): mixed => $this->container->call($check);
        $readiness = new Readiness($this->lazy(Database::class), $this->keys(), array_map($check, $this->app->checks));

        return new EntryPoints(
            $readiness,
            $this->app->isDebug || $hosts->listed !== [] ? $hosts : null,
            $this->app->isDebug ? $this->documentation() : null,
        );
    }

    /**
     * The middlewares of the API around its routes.
     */
    private function pipeline(PhpErrors $errors, Failures $failures): Pipeline
    {
        $routes = new RouteHandler($this->app->router, $failures, $this->container);
        $isTool = static fn(Endpoint $endpoint): bool => $endpoint->route->isTool;
        $tools = array_values(array_filter($this->app->router->endpoints, $isTool));
        $server = new ToolServer($this->identity(), $tools, $this->lazy(RequireSession::class));

        return Pipeline::of(
            $this->container,
            [$errors, ...$this->app->middlewares],
            $tools === [] ? $routes : new McpEndpoint($server, $this->container->make(Hosts::class), $routes),
        );
    }
}
