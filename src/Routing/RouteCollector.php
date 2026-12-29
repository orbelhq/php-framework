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

    /**
     * @param Closure(): mixed $file
     * @return non-empty-list<Route>
     */
    public static function in(Closure $file, string $name): array
    {
        $reading = new self();
        self::$open = $reading;

        try {
            $file();
        } finally {
            self::$open = null;
        }

        if ($reading->routes === []) {
            throw new LogicException(
                "{$name} declares no route. Write one, such as "
                . "Route::get('/v1/orders', OrderQueries::class, 'listOrders'), or delete the file (E1).",
            );
        }

        return $reading->routes;
    }

    public static function add(Route $route): void
    {
        if (self::$open === null) {
            throw new LogicException(
                "{$route->path}: a route is declared in src/<Domain>/EntryPoints/<Name>Routes.php, "
                . 'that the kernel reads at the start (E1).',
            );
        }

        self::$open->routes[] = $route;
    }
}
