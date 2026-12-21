<?php

declare(strict_types=1);

namespace Orbel\Mcp;

/**
 * The tools that an MCP server offers.
 *
 * Orbel implements it: do not implement it in a project, as a minor release may add a method to it.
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
