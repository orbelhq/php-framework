<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Orbel\Persistence\Mapping\ListMapping;
use Orbel\Persistence\Mapping\Mapping;

/** @internal */
final readonly class AggregateWriter
{
    /** The most values that the three databases take in one statement. */
    private const int MAX_VALUES = 32_000;

    public function __construct(private Transaction $transaction, private string $table, private Mapping $mapping) {}

    public function add(Snapshot $new): void
    {
        $this->insert($this->table, [[...$new->columns, 'version' => 1]]);

        foreach ($this->mapping->lists as $field => $list) {
            $this->fill($list, $new->id, $new->lists[$field] ?? []);
        }
    }

    public function change(Snapshot $new, Snapshot $before, int $version): void
    {
        $this->changeColumns($new, $version);

        foreach ($this->mapping->lists as $field => $list) {
            $items = $new->lists[$field] ?? [];

            if ($items === ($before->lists[$field] ?? [])) {
                continue;
            }

            $this->clear($list, $new->id);
            $this->fill($list, $new->id, $items);
        }
    }

    private function changeColumns(Snapshot $new, int $version): void
    {
        $set = implode(' = ?, ', array_keys($new->columns)) . ' = ?, version = version + 1';
        $sql = "UPDATE {$this->table} SET {$set} WHERE id = ? AND version = ?";
        $values = [...array_values($new->columns), $new->id, $version];

        $this->refuseStale($this->transaction->execute($sql, ...$values));
    }

    public function remove(Snapshot $stored, int $version): void
    {
        foreach ($this->mapping->lists as $list) {
            $this->clear($list, $stored->id);
        }

        $sql = "DELETE FROM {$this->table} WHERE id = ? AND version = ?";
        $this->refuseStale($this->transaction->execute($sql, $stored->id, $version));
    }

    private function clear(ListMapping $list, string $id): void
    {
        $this->transaction->execute("DELETE FROM {$list->table} WHERE {$list->owner} = ?", $id);
    }

    /** @param list<array<string, bool|int|string|null>> $items */
    private function fill(ListMapping $list, string $id, array $items): void
    {
        $lines = [];

        foreach ($items as $position => $item) {
            $lines[] = [$list->owner => $id, 'position' => $position, ...$item];
        }

        $this->insert($list->table, $lines);
    }

    /** @param list<array<string, bool|int|string|null>> $lines they have the same columns */
    private function insert(string $table, array $lines): void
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
            $this->transaction->execute("INSERT INTO {$table} ({$names}) VALUES {$places}", ...$values);
        }
    }

    private function refuseStale(int $lines): void
    {
        if ($lines === 0) {
            throw new StaleObject("A line of {$this->table} changed since it was read.", false);
        }
    }
}
