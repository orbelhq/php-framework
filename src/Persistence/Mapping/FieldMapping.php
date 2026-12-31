<?php

declare(strict_types=1);

namespace Orbel\Persistence\Mapping;

use Orbel\Persistence\Row;

/** @internal */
interface FieldMapping
{
    /** @return non-empty-list<string> */
    public function columns(): array;

    public function isOptional(string $column): bool;

    public function isIdentifier(): bool;

    /** @return array<string, bool|int|string|null> by column */
    public function write(mixed $value): array;

    /** @return list<string> the identifiers of the files that this value names */
    public function files(mixed $value): array;

    public function read(Row $row): mixed;
}
