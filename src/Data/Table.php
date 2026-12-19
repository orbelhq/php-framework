<?php

declare(strict_types=1);

namespace Orbel\Data;

use Orbel\Http\Page;
use Orbel\Http\Paginated;

/**
 * The rows of one resource, keyed by an integer id. Every row comes back with its `id`.
 */
interface Table
{
    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array;

    /**
     * Returns one page of rows, ordered by id, with the total number of rows.
     *
     * @return Paginated<array<string, mixed>>
     */
    public function paginate(Page $page): Paginated;

    /**
     * Stores a new row and returns it with its id.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    public function insert(array $values): array;

    /**
     * Changes the given fields of a row and returns the row, or null when it does not exist.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>|null
     */
    public function update(int $id, array $values): ?array;

    public function delete(int $id): bool;
}
