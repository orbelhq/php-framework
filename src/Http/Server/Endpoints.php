<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use LogicException;
use Orbel\Routing\ActionMethod;
use Orbel\Routing\Route;
use Orbel\Routing\RouteMatch;

/** @internal */
final readonly class Endpoints
{
    /** @var array<string, Endpoint> by method and address */
    private array $open;

    /** @var array<string, Endpoint> the ones that answer while a feature is closed */
    private array $closed;

    /**
     * @param list<Route> $routes
     * @param Closure(class-string): object $build gives the action, the guards and the middlewares of a route
     */
    public function __construct(array $routes, Closure $build)
    {
        [$open, $closed] = [[], []];

        foreach ($routes as $route) {
            $call = ActionMethod::of($route->action, $route->actionMethod);
            $open[self::name($route)] = Endpoint::of($route, $call, $build);
            $otherwise = $route->feature?->otherwise();

            if ($otherwise !== null) {
                $closed[self::name($route)] = Endpoint::of($route, $otherwise, $build);
            }
        }

        [$this->open, $this->closed] = [$open, $closed];
    }

    public function of(RouteMatch $match): Endpoint
    {
        $endpoints = $match->isOpen ? $this->open : $this->closed;

        return $endpoints[self::name($match->route)] ?? throw new LogicException('This route has no action.');
    }

    private static function name(Route $route): string
    {
        return "{$route->method} {$route->path}";
    }
}
