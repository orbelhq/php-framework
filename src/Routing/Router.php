<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Request;
use Orbel\Routing\Features\Features;
use Orbel\Routing\Matching\NodeMatch;
use Orbel\Routing\Matching\RouteMatch;
use Orbel\Routing\Matching\RouteNode;

/** @internal */
final readonly class Router
{
    private RouteNode $root;

    /** @param list<Route> $routes */
    public function __construct(array $routes, private Features $features)
    {
        $this->root = new RouteNode();

        foreach ($routes as $route) {
            RouteCheck::check($route);
            $this->root->add($route, explode('/', $route->path));
        }
    }

    public function find(Request $request): RouteMatch
    {
        $allowed = [];
        $asked = self::methodOf($request);

        foreach ($this->root->find(explode('/', $request->path)) as $match) {
            $answering = $this->answering($match, $request->clientIp);

            if (isset($answering[$asked])) {
                return $answering[$asked];
            }

            $allowed += $answering;
        }

        throw self::refusal(array_keys($allowed));
    }

    /** @return string the address as its route writes it, even a closed one, without reading the database */
    public function pathOf(Request $request): string
    {
        foreach ($this->root->find(explode('/', $request->path)) as $match) {
            $route = $match->node->routes[self::methodOf($request)] ?? null;

            if ($route !== null) {
                return $route->path;
            }
        }

        return '';
    }

    /** @return list<Route> without the closed ones that nothing else answers */
    public function routesAt(Request $request): array
    {
        $routes = [];

        foreach ($this->root->find(explode('/', $request->path)) as $match) {
            $answering = $this->answering($match, $request->clientIp);
            $routes += array_map(static fn(RouteMatch $one): Route => $one->route, $answering);
        }

        return $routes === [] ? throw self::refusal([]) : array_values($routes);
    }

    private static function methodOf(Request $request): string
    {
        return $request->method === 'HEAD' ? 'GET' : $request->method;
    }

    /** @param list<string> $methods the ones that this address takes */
    private static function refusal(array $methods): Problem
    {
        if ($methods === []) {
            return new Problem(404, 'route_not_found', 'No route matches.');
        }

        $all = in_array('GET', $methods, true) ? [...$methods, 'HEAD'] : $methods;
        $headers = ['Allow' => implode(', ', $all)];

        return new Problem(405, 'method_not_allowed', 'This address does not take this method.', headers: $headers);
    }

    /** @return array<string, RouteMatch> by method, without the closed ones that nothing else answers */
    private function answering(NodeMatch $match, string $clientIp): array
    {
        return array_filter(array_map(function (Route $route) use ($match, $clientIp): ?RouteMatch {
            $isOpen = $route->feature === null || $this->features->isOpen($route->feature->name, $clientIp);

            return $isOpen || $route->feature?->isAnsweredWhenClosed()
                ? new RouteMatch($route, $isOpen, $match->values)
                : null;
        }, $match->node->routes));
    }
}
