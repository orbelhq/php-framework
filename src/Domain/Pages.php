<?php

declare(strict_types=1);

namespace Orbel\Domain;

/**
 * Where a page sits in a list: the page asked for and the total number of records.
 */
final readonly class Pages
{
    public function __construct(public Page $page, public int $total) {}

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
