<?php

declare(strict_types=1);

namespace Orbel\Routing\Matching;

use Orbel\Http\Message\Request;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCheck;

/**
 * Finds what an address names, without reading the database.
 *
 * @internal
 */
final readonly class RouteTree
{
    private RouteNode $root;

    /** @param list<Route> $routes */
    public function __construct(public array $routes)
    {
        $this->root = new RouteNode();

        foreach ($routes as $route) {
            RouteCheck::check($route);
            $this->root->add($route, explode('/', $route->path));
        }
    }

    /** @return list<NodeMatch> the most exact first */
    public function find(Request $request): array
    {
        return $this->root->find(explode('/', $request->path));
    }

    /** @return string the address as its route writes it, even a closed one */
    public function pathOf(Request $request): string
    {
        foreach ($this->find($request) as $match) {
            $route = $match->node->routes[self::methodOf($request)] ?? null;

            if ($route !== null) {
                return $route->path;
            }
        }

        return '';
    }

    public static function methodOf(Request $request): string
    {
        return $request->method === 'HEAD' ? 'GET' : $request->method;
    }
}
