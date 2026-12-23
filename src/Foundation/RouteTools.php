<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Orbel\Mcp\Tools;
use Orbel\Routing\Endpoint;
use Orbel\Routing\OpenApi;
use Override;

/**
 * The routes that are tools: lists them, and calls the one that a tool names.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RouteTools implements Tools
{
    /**
     * @param list<Endpoint> $endpoints
     */
    public function __construct(private array $endpoints, private ToolCalls $calls) {}

    #[Override]
    public function list(): array
    {
        return array_map(static fn(Endpoint $endpoint): array => [
            'name' => $endpoint->route->operation(),
            'title' => $endpoint->route->summary,
            'description' => trim($endpoint->route->summary . "\n\n" . $endpoint->route->description),
            'inputSchema' => OpenApi::inputSchema($endpoint),
            'annotations' => [
                'readOnlyHint' => $endpoint->route->method === 'GET',
                'destructiveHint' => $endpoint->route->method !== 'GET',
            ],
        ], $this->endpoints);
    }

    #[Override]
    public function call(string $name, array $arguments): ?array
    {
        $endpoint = array_find(
            $this->endpoints,
            static fn(Endpoint $endpoint): bool => $endpoint->route->operation() === $name,
        );

        return $endpoint === null ? null : $this->calls->call($endpoint, $arguments);
    }
}
