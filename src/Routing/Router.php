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
    public function __construct(array $routes, bool $isLocal)
    {
        $this->root = new RouteNode();

        foreach ($routes as $route) {
            $call = ActionMethod::of($route->action, $route->actionMethod);
            RouteCheck::check($route, $call);
            $answering = $route->feature === null || $isLocal ? $call : $route->feature->otherwise();

            if ($answering !== null) {
                $this->root->add(Endpoint::of($route, $answering), explode('/', $route->path));
            }
        }
    }

    public function find(string $method, string $path): RouteMatch
    {
        $allowed = [];
        $asked = $method === 'HEAD' ? 'GET' : $method;

        foreach ($this->root->find(explode('/', $path)) as $match) {
            $endpoint = $match->node->endpoints[$asked] ?? null;

            if ($endpoint !== null) {
                return new RouteMatch($endpoint, $match->values);
            }

            $allowed += $match->node->endpoints;
        }

        if ($allowed === []) {
            throw new Problem(404, 'route_not_found', 'No route matches.');
        }

        $methods = [...array_keys($allowed), ...(isset($allowed['GET']) ? ['HEAD'] : [])];

        $headers = ['Allow' => implode(', ', $methods)];

        throw new Problem(405, 'method_not_allowed', 'This address does not take this method.', headers: $headers);
    }
}
