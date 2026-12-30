<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use LogicException;

/** @internal */
final class RouteCollector
{
    /** `Route::get(…)` is a whole instruction, so a route finds here the file that is open. */
    private static ?self $open = null;

    /** @var list<Route> */
    private array $routes = [];

    /** @var list<class-string> */
    private array $globalMiddlewares = [];

    /**
     * @param Closure(): mixed $file
     */
    public static function in(Closure $file, string $name): RouteFile
    {
        $reading = new self();
        self::$open = $reading;

        try {
            $file();
        } finally {
            self::$open = null;
        }

        if ($reading->routes === [] && $reading->globalMiddlewares === []) {
            throw new LogicException(
                "{$name} declares no route. Write one, such as "
                . "Route::get('/v1/orders', OrderQueries::class, 'listOrders'), or delete the file (E1).",
            );
        }

        return new RouteFile($name, $reading->routes, $reading->globalMiddlewares);
    }

    public static function add(Route $route): void
    {
        self::open($route->path)->routes[] = $route;
    }

    /** @param class-string $middleware */
    public static function addGlobalMiddleware(string $middleware): void
    {
        self::open($middleware)->globalMiddlewares[] = $middleware;
    }

    private static function open(string $declared): self
    {
        return self::$open ?? throw new LogicException(
            "{$declared}: a route or a global middleware is declared in src/<Domain>/EntryPoints/<Name>Routes.php, "
            . 'that the core reads at the start (E1).',
        );
    }
}
