<?php

declare(strict_types=1);

namespace Orbel\Domain;

use Closure;

/**
 * One page of a list. Returned by a controller, it is sent as
 * `{"data": [...], "meta": {"page": 2, "per_page": 20, "total": 53, "last_page": 3}}`.
 *
 * @template-covariant T
 */
final readonly class Page
{
    /**
     * @param list<T> $rows
     * @param int $total how many rows the whole list has
     */
    public function __construct(public array $rows, public int $total, public PageRequest $request) {}

    /**
     * The same page with each row turned into something else, such as its response:
     * `$page->map(UserResponse::of(...))`.
     *
     * @template U
     *
     * @param Closure(T): U $callback
     *
     * @return self<U>
     */
    public function map(Closure $callback): self
    {
        return new self(array_map($callback, $this->rows), $this->total, $this->request);
    }

    /**
     * @return array{page: int, per_page: int, total: int, last_page: int}
     */
    public function meta(): array
    {
        $size = $this->request->size;

        return [
            'page' => $this->request->number,
            'per_page' => $size,
            'total' => $this->total,
            'last_page' => max(1, intdiv($this->total + $size - 1, $size)),
        ];
    }
}
