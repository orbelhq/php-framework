<?php

declare(strict_types=1);

namespace Orbel\Routing;

use InvalidArgumentException;

/**
 * The routes by path. A literal segment wins over a parameter, whatever the order of declaration. A search reads one
 * segment at a time: its cost follows the length of the path, not the number of routes.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class RouteTree
{
    private Branch $root;

    public function __construct()
    {
        $this->root = new Branch();
    }

    /**
     * @throws InvalidArgumentException when another route has the same method and paths
     */
    public function add(Endpoint $endpoint): void
    {
        $grow = static fn(Branch $branch, Segment $segment): Branch => $branch->grow($segment);
        $branch = array_reduce($endpoint->action->segments, $grow, $this->root);
        $method = $endpoint->route->method;

        if (isset($branch->endpoints[$method])) {
            throw new InvalidArgumentException('It is declared twice.');
        }

        $branch->endpoints[$method] = $endpoint;
    }

    /**
     * The routes of the path of a request, still percent-encoded; null when no route has it. A `/` at its end does not
     * count, and `//` is a part of its own, which no route takes.
     */
    public function match(string $path): ?RouteMatch
    {
        $parts = self::parts($path);
        $reached = array_reduce($parts, self::follow(...), [$this->root]);
        $branch = array_find($reached, static fn(Branch $branch): bool => $branch->endpoints !== []);

        return $branch === null || $branch->endpoints === [] ? null : new RouteMatch($branch->endpoints, $parts);
    }

    /**
     * The places that a part leads to, in their order of preference: a literal, then a parameter.
     *
     * @param list<Branch> $reached
     *
     * @return list<Branch>
     */
    private static function follow(array $reached, string $part): array
    {
        return array_merge(...array_map(static fn(Branch $branch): array => $branch->follow($part), $reached));
    }

    /**
     * Each part is decoded once, after the cut: `%2F` never splits a path.
     *
     * @return list<string>
     */
    private static function parts(string $path): array
    {
        $trimmed = str_ends_with($path, '/') ? substr($path, 0, -1) : $path;

        return $trimmed === '' ? [] : array_map(rawurldecode(...), explode('/', substr($trimmed, 1)));
    }
}
