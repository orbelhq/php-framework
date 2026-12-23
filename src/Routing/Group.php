<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Orbel\Session\RequireSession;
use Psr\Http\Server\MiddlewareInterface;

/**
 * Routes that share a prefix and its guards: a guard is written once, and no route inside can miss it.
 *
 * ```php
 * Route::group('/orders/{id:int}')->requireSession()->routes([
 *     Route::get('', [OrderController::class, 'show']),
 *     Route::post('/cancel', [OrderController::class, 'cancel']),
 * ])
 * ```
 *
 * @phpstan-import-type Middleware from Route
 */
final class Group
{
    /** @var list<Middleware> */
    private array $middlewares = [];

    /** @var list<Route|self> */
    private array $routes = [];

    /**
     * @internal {@see Route::group()} starts a group
     */
    public function __construct(private readonly string $prefix) {}

    /**
     * Runs the middlewares around each route of the group.
     *
     * @param Middleware ...$middlewares
     */
    public function use(string|MiddlewareInterface ...$middlewares): self
    {
        $group = clone $this;
        $group->middlewares = [...$this->middlewares, ...array_values($middlewares)];

        return $group;
    }

    /**
     * Answers `401` to a request of the group without a valid session.
     */
    public function requireSession(): self
    {
        return $this->use(RequireSession::class);
    }

    /**
     * @param list<Route|self> $routes
     */
    public function routes(array $routes): self
    {
        $group = clone $this;
        $group->routes = $routes;

        return $group;
    }

    /**
     * Every route of the list, those of its groups with their prefix and their middlewares.
     *
     * @internal
     *
     * @param list<Route|self> $routes
     *
     * @return list<Route>
     */
    public static function flatten(array $routes): array
    {
        return array_merge(...array_map(
            static fn(Route|self $route): array => $route instanceof self ? $route->all() : [$route],
            $routes,
        ));
    }

    /**
     * @return list<Route>
     */
    private function all(): array
    {
        return array_map(
            fn(Route $route): Route => $route->within($this->prefix, $this->middlewares),
            self::flatten($this->routes),
        );
    }
}
