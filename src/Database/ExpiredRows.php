<?php

declare(strict_types=1);

namespace Orbel\Database;

use Generator;

/**
 * The rows of a table whose `expires_at`, in seconds since 1970, is over. They are deleted a few at a time: one
 * `DELETE` of them all would hold its rows to its end, which stops the inserts of MySQL, and would be undone where it
 * outlasts the limit of a statement.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ExpiredRows
{
    /** How many rows are deleted at once: MySQL does it in a few hundredths of a second. */
    public const int BATCH = 1_000;

    /**
     * @param string $table with the columns `id`, its primary key, and `expires_at`, which has an index
     */
    public function __construct(private Database $database, private string $table) {}

    public function delete(): void
    {
        $batches = $this->deleting();

        while ($batches->valid()) {
            $batches->next();
        }
    }

    /**
     * The same, which stops after each batch: the caller goes on when it wants.
     *
     * @return Generator<int, null, void, void>
     */
    public function deleting(): Generator
    {
        $now = time();

        while ($this->deleteBatch($now)) {
            yield;
        }
    }

    /**
     * @return bool whether others may be left
     */
    private function deleteBatch(int $now): bool
    {
        $expired = sprintf('SELECT id FROM %s WHERE expires_at <= ? LIMIT %d', $this->table, self::BATCH);
        $ids = array_column($this->database->select($expired, [$now]), 'id');

        if ($ids === []) {
            return false;
        }

        // A row that was written again in the meantime stays.
        $places = implode(', ', array_fill(0, count($ids), '?'));
        $delete = sprintf('DELETE FROM %s WHERE id IN (%s) AND expires_at <= ?', $this->table, $places);

        // None is deleted when another machine did it first. A transaction of MySQL would read them again without end.
        return $this->database->run($delete, [...$ids, $now]) > 0 && count($ids) === self::BATCH;
    }
}
