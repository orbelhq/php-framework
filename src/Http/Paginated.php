<?php

declare(strict_types=1);

namespace Orbel\Http;

use Closure;

/**
 * One page of a list and the total number of items. Returned by a controller, it is rendered as
 * `{"data": [...], "meta": {"page": 2, "per_page": 20, "total": 53, "last_page": 3}}`.
 *
 * @template-covariant T
 */
final readonly class Paginated
{
    /**
     * @param list<T> $items
     */
    public function __construct(public array $items, public int $total, public Page $page) {}

    /**
     * Turns each item into something else, usually a resource.
     *
     * @template U
     *
     * @param Closure(T): U $callback
     *
     * @return self<U>
     */
    public function map(Closure $callback): self
    {
        return new self(array_map($callback, $this->items), $this->total, $this->page);
    }

    /**
     * @return array{page: int, per_page: int, total: int, last_page: int}
     */
    public function meta(): array
    {
        return [
            'page' => $this->page->number,
            'per_page' => $this->page->size,
            'total' => $this->total,
            'last_page' => max(1, intdiv($this->total + $this->page->size - 1, $this->page->size)),
        ];
    }
}
