<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use Closure;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Http\Server\IncomingRequest;
use Orbel\Http\Server\Middlewares;
use Orbel\Routing\Features\Features;
use Orbel\Routing\Matching\RouteMatch;
use Orbel\Routing\Route;
use Orbel\Routing\Router;

/** @internal */
final readonly class Endpoints
{
    /** @var array<string, Endpoint> by method and address */
    private array $open;

    /** @var array<string, Endpoint> the ones that answer while a feature is closed */
    private array $closed;

    /** @var array<string, Middlewares> the ones of each route */
    private array $middlewares;

    /** @param list<Route> $routes */
    public function __construct(
        array $routes,
        EndpointBuilder $build,
        private Middlewares $globalMiddlewares,
        private Features $features,
    ) {
        [$open, $closed, $middlewares] = [[], [], []];

        foreach ($routes as $route) {
            $name = self::name($route);
            $open[$name] = $build->of($route);
            $middlewares[$name] = $build->middlewares($route->middlewares);
            $otherwise = $route->feature?->otherwise();

            if ($otherwise !== null) {
                $closed[$name] = $build->ofAction($route, $otherwise);
            }
        }

        [$this->open, $this->closed, $this->middlewares] = [$open, $closed, $middlewares];
    }

    /** @throws Problem when a feature hides this address from who calls */
    public function of(RouteMatch $match, Caller $caller): Endpoint
    {
        $route = $match->route;
        $name = self::name($route);

        return $route->feature === null || $this->features->isOpenFor($route->feature->name, $caller)
            ? $this->open[$name] ?? throw self::unknownRoute()
            : $this->closed[$name] ?? throw Router::notFound();
    }

    /**
     * The global middlewares, then the ones of the route (Y5).
     *
     * @param Closure(): OutgoingResponse $answer
     */
    public function throughMiddlewares(RouteMatch $match, IncomingRequest $request, Closure $answer): OutgoingResponse
    {
        $middlewares = $this->middlewares[self::name($match->route)] ?? throw self::unknownRoute();
        $insideRoute = static fn(): OutgoingResponse => $middlewares->around($request, $answer);

        return $this->globalMiddlewares->around($request, $insideRoute);
    }

    private static function name(Route $route): string
    {
        return "{$route->method} {$route->path}";
    }

    private static function unknownRoute(): LogicException
    {
        return new LogicException('This route was not there at the start.');
    }
}
