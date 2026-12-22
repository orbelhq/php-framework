<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Mcp\Tools;
use Orbel\Routing\OpenApi;
use Orbel\Routing\Route;
use Override;

/**
 * The routes exposed as MCP tools: lists them, and calls the route of a tool by its name.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RouteTools implements Tools
{
    /**
     * @param list<Route> $routes
     */
    public function __construct(private array $routes, private RouteCalls $calls) {}

    #[Override]
    public function list(): array
    {
        return array_map(static fn(Route $route): array => [
            'name' => $route->toolName,
            'title' => $route->summary,
            'description' => trim($route->summary . "\n\n" . $route->description),
            'inputSchema' => OpenApi::inputSchema($route),
            'annotations' => [
                'readOnlyHint' => $route->method === 'GET',
                'destructiveHint' => $route->method !== 'GET',
            ],
        ], $this->routes);
    }

    #[Override]
    public function call(string $name, array $arguments): ?array
    {
        $route = array_find($this->routes, static fn(Route $route): bool => $route->toolName === $name);

        return $route === null ? null : $this->calls->call($route, $arguments);
    }
}
