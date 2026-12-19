<?php

declare(strict_types=1);

namespace Orbel\Mcp;

/**
 * The tools that an MCP server offers.
 */
interface Tools
{
    /**
     * @return list<array<string, mixed>> each tool: name, description and inputSchema
     */
    public function list(): array;

    /**
     * @param array<mixed> $arguments
     *
     * @return array<string, mixed>|null the tool result, or null when no tool has this name
     */
    public function call(string $name, array $arguments): ?array;
}
