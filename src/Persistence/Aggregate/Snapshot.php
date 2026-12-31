<?php

declare(strict_types=1);

namespace Orbel\Persistence\Aggregate;

/**
 * @internal
 * @phpstan-type Line array<string, bool|int|string|null>
 */
final readonly class Snapshot
{
    /**
     * @param Line $columns
     * @param array<string, list<Line>> $lists by field
     * @param list<string> $files the identifiers of the files that it names
     */
    public function __construct(
        public string $id,
        public array $columns,
        public array $lists,
        public array $files = [],
    ) {}

    /** @param Line $columns */
    public function with(array $columns): self
    {
        return new self($this->id, [...$this->columns, ...$columns], $this->lists, $this->files);
    }

    public function isSameAs(self $other): bool
    {
        return $this->columns === $other->columns && $this->lists === $other->lists;
    }
}
