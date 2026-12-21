<?php

declare(strict_types=1);

namespace Orbel\Routing;

/**
 * The routes that `Router::resource()` declared, by action.
 */
final readonly class ResourceRoutes
{
    /**
     * @param array<string, Route> $routes action => route
     */
    public function __construct(private array $routes) {}

    /**
     * Exposes the actions as MCP tools, all of them or only some.
     *
     * @param list<string>|null $only a subset of index, show, store, update and destroy
     */
    public function mcp(?array $only = null): self
    {
        $exposed = $only === null ? $this->routes : array_intersect_key($this->routes, array_flip($only));

        foreach ($exposed as $route) {
            $route->mcp();
        }

        return $this;
    }
}
