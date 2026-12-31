<?php

declare(strict_types=1);

namespace Orbel\Persistence\Aggregate;

use Orbel\Persistence\Mapping\ListMapping;
use Orbel\Persistence\Transaction\StaleObject;
use Orbel\Persistence\Transaction\Transaction;

/**
 * Another table can name an entity of an aggregate, so its line stays when it changes.
 *
 * @internal
 * @phpstan-import-type Line from Snapshot
 */
final readonly class EntityWriter
{
    /** The database looks for each line in the list of all of them: SQLite is six times slower with 500. */
    private const int MAX_CHANGES = 50;

    /** @param string $id the one of the aggregate that holds the list */
    public function __construct(private Transaction $transaction, private ListMapping $list, private string $id) {}

    /**
     * @param list<Line> $lines
     * @param list<Line> $before
     */
    public function change(array $lines, array $before): void
    {
        $now = array_column($lines, null, 'id');
        $stored = array_column($before, null, 'id');

        $this->remove(array_diff_key($stored, $now));
        $this->update(array_intersect_key($now, $stored), $stored);
        new TableWriter($this->transaction, $this->list->table)->insert(array_values(array_diff_key($now, $stored)));
    }

    /** @param array<Line> $lines */
    private function remove(array $lines): void
    {
        foreach (array_chunk(array_column($lines, 'id'), TableWriter::MAX_VALUES - 1) as $ids) {
            $this->transaction->execute("DELETE FROM {$this->list->table} {$this->among()}", $this->id, $ids);
        }
    }

    /**
     * @param array<Line> $lines
     * @param array<Line> $stored
     */
    private function update(array $lines, array $stored): void
    {
        $columns = [];

        foreach ($lines as $id => $line) {
            $different = self::difference($line, $stored[$id] ?? []);
            $columns += $different;

            if ($different === []) {
                unset($lines[$id]);
            }
        }

        foreach (array_chunk($lines, self::MAX_CHANGES) as $some) {
            $this->updateTogether($some, array_keys($columns));
        }
    }

    /**
     * @param Line $line
     * @param Line $stored
     * @return Line
     */
    private static function difference(array $line, array $stored): array
    {
        $isDifferent = static fn(mixed $value, string $column): bool => $value !== ($stored[$column] ?? null);

        return array_filter($line, $isDifferent, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param list<Line> $lines
     * @param list<string> $columns
     */
    private function updateTogether(array $lines, array $columns): void
    {
        $ids = array_column($lines, 'id');
        $whens = str_repeat(' WHEN ? THEN ?', count($ids));
        $sets = [];
        $values = [];

        foreach ($columns as $column) {
            // PostgreSQL gives to each value the type of the column that ends the CASE.
            $sets[] = "{$column} = CASE id{$whens} ELSE {$column} END";
            array_push($values, ...array_merge(...array_map(null, $ids, array_column($lines, $column))));
        }

        $sql = "UPDATE {$this->list->table} SET " . implode(', ', $sets) . " {$this->among()}";

        if ($this->transaction->execute($sql, ...[...$values, $this->id, $ids]) !== count($ids)) {
            throw new StaleObject("A line of {$this->list->table} changed since it was read.", false);
        }
    }

    private function among(): string
    {
        return "WHERE {$this->list->owner} = ? AND id IN (?)";
    }
}
