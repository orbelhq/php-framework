<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

/** @internal */
final readonly class Result
{
    /**
     * @param list<array<mixed>> $rows
     * @param int $count how many lines the statement found or changed
     */
    public function __construct(public array $rows, public int $count) {}

    /** @return list<mixed> the first value of each line */
    public function firstColumn(): array
    {
        return array_map(static fn(array $row): mixed => array_first($row), $this->rows);
    }
}
