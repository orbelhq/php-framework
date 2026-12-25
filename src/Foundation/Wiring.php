<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;
use Orbel\Cache\Cache;
use Orbel\Cache\Counter;
use Orbel\Container\Container;
use Orbel\Database\Database;
use Orbel\Database\Prunable;
use Orbel\Idempotency\Keys;
use Orbel\Log\RequestLog;
use Orbel\Log\RequestLogger;
use Orbel\Routing\Endpoint;
use Orbel\Session\RequireSession;
use Orbel\Session\SessionStore;
use Orbel\Throttle\Throttle;
use Psr\Http\Server\MiddlewareInterface;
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
    public function __construct(private Application $app, private Container $container) {}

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

    public function ports(): Ports
    {
        return new Ports($this->app, $this->container);
    }

    public function pruner(): Pruner
    {
        return new Pruner($this->container->make(Cache::class), $this->prunables(...));
    }

    /**
     * The services that keep rows in the database for a time: those of Orbel do.
     *
     * @return list<Prunable>
     */
    private function prunables(): array
    {
        $stores = [
            $this->container->make(SessionStore::class),
            $this->container->make(Counter::class),
            $this->keys(),
        ];

        return array_values(array_filter(
            $stores,
            static fn(?object $store): bool => $store instanceof Prunable,
        ));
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
        $logger = $this->container->make(LoggerInterface::class);
        $database = new DatabaseState($this->lazy(Database::class), $logger);
        $readiness = new Readiness($database, $this->keys(), $this->checks());

        return new EntryPoints(
            $readiness,
            $this->app->isDebug || $hosts->listed !== [] ? $hosts : null,
            $this->app->isDebug ? $this->documentation() : null,
        );
    }

    /**
     * What `/ready` checks beside the database: what the project adds, and the counter when the API, a group or a route
     * limits its clients, as a full disk would then answer `503` to all of them.
     *
     * @return list<Closure(): mixed>
     */
    private function checks(): array
    {
        $call = fn(Closure $check): Closure => fn(): mixed => $this->container->call($check);
        $checks = array_map($call, $this->app->checks);

        return $this->isLimited()
            ? [...$checks, fn(): int => $this->container->make(Counter::class)->increment('orbel.ready', 60)]
            : $checks;
    }

    /**
     * Whether a `Throttle`, or its class, is a middleware of the API or of one of its routes, which have those of their
     * groups.
     */
    private function isLimited(): bool
    {
        $isThrottle = static fn(string|MiddlewareInterface $middleware): bool => $middleware instanceof Throttle
            || $middleware === Throttle::class;
        $isRouteLimited = static fn(Endpoint $endpoint): bool => array_any($endpoint->route->middlewares, $isThrottle);

        return array_any($this->app->middlewares, $isThrottle)
            || array_any($this->app->router->endpoints, $isRouteLimited);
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
