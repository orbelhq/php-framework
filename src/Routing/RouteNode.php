<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;

/** @internal */
final class RouteNode
{
    /** @var array<string, Endpoint> by method */
    public private(set) array $endpoints = [];

    /** @var array<string, self> by exact text */
    private array $exact = [];

    private ?self $any = null;

    /** @param list<string> $parts */
    public function add(Endpoint $endpoint, array $parts): void
    {
        if ($parts !== []) {
            $this->next($parts[0])->add($endpoint, array_slice($parts, 1));

            return;
        }

        $route = $endpoint->route;

        $other = $this->endpoints[$route->method] ?? null;

        if ($other !== null) {
            throw new LogicException(
                "{$route->method} {$route->path} and {$other->route->path} are the same address. Keep one (E1).",
            );
        }

        $this->endpoints[$route->method] = $endpoint;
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
            return $this->endpoints === [] ? [] : [new NodeMatch($this, $values)];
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
