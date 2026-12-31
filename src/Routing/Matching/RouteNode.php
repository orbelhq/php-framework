<?php

declare(strict_types=1);

namespace Orbel\Routing\Matching;

use LogicException;
use Orbel\Routing\Route;

/** @internal */
final class RouteNode
{
    /** @var array<string, Route> by method */
    public private(set) array $routes = [];

    /** @var array<string, self> by exact text */
    private array $exact = [];

    private ?self $any = null;

    /** @param list<string> $parts */
    public function add(Route $route, array $parts): void
    {
        if ($parts !== []) {
            $this->next($parts[0])->add($route, array_slice($parts, 1));

            return;
        }

        $other = $this->routes[$route->method] ?? null;

        if ($other !== null) {
            throw new LogicException(
                "{$route->method} {$route->path} and {$other->path} are the same address. Keep one (E1).",
            );
        }

        $this->routes[$route->method] = $route;
    }

    /**
     * `/v1/orders/search` goes before `/v1/orders/{orderId}`.
     *
     * @param list<string> $parts
     * @param list<string> $values
     * @return list<NodeMatch>
     */
    public function find(array $parts, array $values = []): array
    {
        if ($parts === []) {
            return $this->routes === [] ? [] : [new NodeMatch($this, $values)];
        }

        $part = rawurldecode((string) array_shift($parts));
        $exact = isset($this->exact[$part]) ? $this->exact[$part]->find($parts, $values) : [];
        $any = $part === '' ? null : $this->any?->find($parts, [...$values, $part]);

        return [...$exact, ...($any ?? [])];
    }

    private function next(string $part): self
    {
        if (str_starts_with($part, '{')) {
            return $this->any ??= new self();
        }

        return $this->exact[$part] ??= new self();
    }
}
