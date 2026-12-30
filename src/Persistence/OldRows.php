<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use DateTimeImmutable;

/**
 * Each new line of a table takes several old ones away, so the table never grows for ever (P21).
 *
 * @internal
 */
final readonly class OldRows
{
    private const int AT_ONCE = 10;

    /** @param string $time the column that says when a line is old */
    public function __construct(private string $table, private string $key, private string $time) {}

    public function removeBatch(Transaction $transaction, DateTimeImmutable $before): void
    {
        $rows = $transaction->rowsForUpdateSkipLocked(
            "SELECT {$this->key} FROM {$this->table} WHERE {$this->time} <= ? ORDER BY {$this->time} LIMIT "
                . self::AT_ONCE,
            $before,
        );

        if ($rows === []) {
            return;
        }

        $keys = array_map(fn(Row $row): string => $row->text($this->key), $rows);
        $transaction->execute("DELETE FROM {$this->table} WHERE {$this->key} IN (?)", $keys);
    }
}
