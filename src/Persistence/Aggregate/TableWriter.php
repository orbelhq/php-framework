<?php

declare(strict_types=1);

namespace Orbel\Persistence\Aggregate;

use Orbel\Persistence\Transaction\Transaction;

/**
 * @internal
 * @phpstan-import-type Line from Snapshot
 */
final readonly class TableWriter
{
    /** The most values that the three databases take in one statement. */
    public const int MAX_VALUES = 32_000;

    public function __construct(private Transaction $transaction, private string $table) {}

    /** @param list<Line> $lines they have the same columns */
    public function insert(array $lines): void
    {
        if ($lines === []) {
            return;
        }

        $columns = array_keys($lines[0]);
        $names = implode(', ', $columns);
        $placeholders = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';

        foreach (array_chunk($lines, max(1, intdiv(self::MAX_VALUES, count($columns)))) as $some) {
            $values = array_merge(...array_map(array_values(...), $some));
            $places = implode(', ', array_fill(0, count($some), $placeholders));
            $this->transaction->execute("INSERT INTO {$this->table} ({$names}) VALUES {$places}", ...$values);
        }
    }
}
