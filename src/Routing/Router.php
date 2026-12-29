<?php

declare(strict_types=1);

namespace Orbel\Routing;

use Orbel\Http\Problem;

/** @internal */
final readonly class Router
{
    private RouteNode $root;

    /**
     * @param list<Route> $routes
     * @param bool $isLocal a feature that nobody opened is closed on a server, and open on the machine of a developer
     */
    public function __construct(array $routes, private bool $isLocal)
    {
        $this->root = new RouteNode();

        foreach ($routes as $route) {
            $this->root->add(Endpoint::of($route), explode('/', $route->path));
        }
    }

    public function find(string $method, string $path): RouteMatch
    {
        $allowed = [];
        $asked = $method === 'HEAD' ? 'GET' : $method;

        foreach ($this->root->find(explode('/', $path)) as $match) {
            $open = $this->open($match->node->endpoints);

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
    private function open(array $endpoints): array
    {
        return array_filter(array_map(
            fn(Endpoint $one): ?Endpoint => $one->route->feature === null || $this->isLocal ? $one : $one->otherwise,
            $endpoints,
        ));
    }
}
