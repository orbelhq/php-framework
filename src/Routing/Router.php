<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Closure;
use Orbel\Http\Problem;
use Orbel\Http\Request;

/** @internal */
final readonly class Router
{
    private RouteNode $root;

    /**
     * @param list<Route> $routes
     * @param Closure(class-string): object $build gives the action of a route
     */
    public function __construct(array $routes, Closure $build, private Features $features)
    {
        $this->root = new RouteNode();

        foreach ($routes as $route) {
            $this->root->add(Endpoint::of($route, $build), explode('/', $route->path));
        }
    }

    public function find(Request $request): RouteMatch
    {
        $allowed = [];
        $asked = $request->method === 'HEAD' ? 'GET' : $request->method;

        foreach ($this->root->find(explode('/', $request->path)) as $match) {
            $open = $this->open($match->node->endpoints, $request->clientIp);

            if (isset($open[$asked])) {
                return new RouteMatch($open[$asked], $match->values);
            }

            $allowed += $open;
        }

        if ($allowed === []) {
            throw new Problem(404, 'route_not_found', 'No route matches.');
        }

        $methods = [...array_keys($allowed), ...(isset($allowed['GET']) ? ['HEAD'] : [])];

        $headers = ['Allow' => implode(', ', $methods)];

        throw new Problem(405, 'method_not_allowed', 'This address does not take this method.', headers: $headers);
    }

    /**
     * @param array<string, Endpoint> $endpoints
     * @return array<string, Endpoint>
     */
    private function open(array $endpoints, string $clientIp): array
    {
        return array_filter(array_map(function (Endpoint $endpoint) use ($clientIp): ?Endpoint {
            $feature = $endpoint->route->feature;
            $isOpen = $feature === null || $this->features->isOpen($feature->name, $clientIp);

            return $isOpen ? $endpoint : $endpoint->otherwise;
        }, $endpoints));
    }
}
