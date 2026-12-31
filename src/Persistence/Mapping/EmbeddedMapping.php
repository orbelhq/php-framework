<?php

declare(strict_types=1);

namespace Orbel\Persistence\Mapping;

use Orbel\Persistence\Row;
use Override;

/** @internal */
final readonly class EmbeddedMapping implements FieldMapping
{
    public function __construct(private Mapping $mapping, private bool $isOptional) {}

    #[Override]
    public function columns(): array
    {
        return $this->mapping->columns;
    }

    #[Override]
    public function isOptional(string $column): bool
    {
        return in_array($column, $this->columns(), true)
            && ($this->isOptional || $this->mapping->isOptional($column));
    }

    #[Override]
    public function isIdentifier(): bool
    {
        return false;
    }

    #[Override]
    public function write(mixed $value): array
    {
        return is_object($value) ? $this->mapping->write($value) : $this->mapping->writeNothing();
    }

    #[Override]
    public function files(mixed $value): array
    {
        return is_object($value) ? $this->mapping->files($value) : [];
    }

    #[Override]
    public function read(Row $row): ?object
    {
        // An empty first column says that there is no value.
        return $this->isOptional && $row->isEmpty($this->mapping->columns[0]) ? null : $this->mapping->build($row);
    }
}
