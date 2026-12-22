<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use Orbel\Http\Page;
use Orbel\Http\Paginated;

/**
 * The rows of one resource, keyed by an integer id. Every row comes back with its `id`.
 *
 * Orbel implements it: do not implement it in a project, as a minor release may add a method to it.
 */
interface Table
{
    /**
     * @return array<array-key, mixed>|null
     */
    public function find(int $id): ?array;

    /**
     * Returns the rows of these ids, keyed by id; an unknown id is left out.
     *
     * @param list<int> $ids
     *
     * @return array<int, array<array-key, mixed>>
     */
    public function findMany(array $ids): array;

    /**
     * Returns one page of rows with the total number of matching rows. The query holds `column => value`
     * filters and `sort`, a column, descending when it starts with `-`: `['role' => 'admin', 'sort' => '-id']`.
     * Rows with the same value follow their id, so the pages never repeat or skip a row, whatever the storage.
     *
     * @param array<string, mixed> $query
     *
     * @return Paginated<array<array-key, mixed>>
     */
    public function paginate(Page $page, array $query = []): Paginated;

    /**
     * Returns the first rows in the order of paginate(), with no total: `firstRows(1, $query)` is the first match.
     * The limit has no ceiling, unlike the size of a page.
     *
     * @param positive-int $limit
     * @param array<string, mixed> $query
     *
     * @return list<array<array-key, mixed>>
     */
    public function firstRows(int $limit, array $query = []): array;

    /**
     * Stores a new row and returns it with its id.
     *
     * @param array<string, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    public function insert(array $values): array;

    /**
     * Stores new rows at once, such as the rows of a seed: one write of a file, one transaction of a database.
     *
     * @param list<array<string, mixed>> $rows
     */
    public function insertMany(array $rows): void;

    /**
     * Changes the given fields of a row and returns the row, or null when it does not exist.
     *
     * @param array<string, mixed> $values
     *
     * @return array<array-key, mixed>|null
     */
    public function update(int $id, array $values): ?array;

    /**
     * Gives the row to the function and writes the values that it returns, as one step: of two changes of the same
     * row at the same time, the second waits, then receives the row that the first wrote. Returns the row with these
     * values, not read again, or null when it does not exist: the function is then not called. It writes nothing when
     * the function returns no value or throws, and never the `id`. The function must be short and must not use the
     * storage: it runs under the lock of the row, of the whole database on SQLite, or of the table on a JSON
     * file.
     *
     * @param Closure(array<array-key, mixed>): array<string, mixed> $change
     *
     * @return array<array-key, mixed>|null
     */
    public function change(int $id, Closure $change): ?array;

    public function delete(int $id): bool;
}
