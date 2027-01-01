<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Routing\Features\Features;
use Orbel\Routing\Matching\NodeMatch;
use Orbel\Routing\Matching\RouteMatch;
use Orbel\Routing\Matching\RouteTree;

/** @internal */
final readonly class Router
{
    public function __construct(private RouteTree $tree, private Features $features) {}

    public function find(Request $request): RouteMatch
    {
        $allowed = [];
        $asked = RouteTree::methodOf($request);

        foreach ($this->tree->find($request) as $match) {
            $answering = $this->answering($match);

            if (isset($answering[$asked])) {
                return $answering[$asked];
            }

            $allowed += $answering;
        }

        throw self::refusal(array_keys($allowed));
    }

    /** @return list<Route> without the closed ones that nothing else answers */
    public function routesAt(Request $request): array
    {
        $routes = [];

        foreach ($this->tree->find($request) as $match) {
            $answering = $this->answering($match);
            $routes += array_map(static fn(RouteMatch $one): Route => $one->route, $answering);
        }

        return $routes === [] ? throw self::refusal([]) : array_values($routes);
    }

    /** @param list<string> $methods the ones that this address takes */
    private static function refusal(array $methods): Problem
    {
        if ($methods === []) {
            return self::notFound();
        }

        $all = in_array('GET', $methods, true) ? [...$methods, 'HEAD'] : $methods;
        $headers = ['Allow' => implode(', ', $all)];

        return new Problem(405, 'method_not_allowed', 'This address does not take this method.', headers: $headers);
    }

    /** The answer too of an address that a feature hides from this caller. */
    public static function notFound(): Problem
    {
        return new Problem(404, 'route_not_found', 'No route matches.');
    }

    /** @return array<string, RouteMatch> by method, without the ones that a feature hides from everybody */
    private function answering(NodeMatch $match): array
    {
        $visible = array_filter($match->node->routes, fn(Route $route): bool => !$this->isHidden($route));

        return array_map(static fn(Route $route): RouteMatch => new RouteMatch($route, $match->values), $visible);
    }

    private function isHidden(Route $route): bool
    {
        $feature = $route->feature;

        return $feature !== null && !$feature->isAnsweredWhenClosed() && $this->features->isOff($feature->name);
    }
}
