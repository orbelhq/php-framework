<?php

declare(strict_types=1);

namespace Orbel\Persistence\Aggregate;

use Orbel\Persistence\Mapping\ListMapping;
use Orbel\Persistence\Mapping\Mapping;
use Orbel\Persistence\Transaction\StaleObject;
use Orbel\Persistence\Transaction\Transaction;

/** @internal */
final readonly class AggregateWriter
{
    public function __construct(private Transaction $transaction, private string $table, private Mapping $mapping) {}

    public function add(Snapshot $new): void
    {
        new TableWriter($this->transaction, $this->table)->insert([[...$new->columns, 'version' => 1]]);

        foreach ($this->mapping->lists as $field => $list) {
            $this->list($list, $new->id)->add($new->lists[$field] ?? []);
        }
    }

    public function change(Snapshot $new, Snapshot $before, int $version): void
    {
        $this->changeColumns($new, $version);

        foreach ($this->mapping->lists as $field => $list) {
            $this->list($list, $new->id)->change($new->lists[$field] ?? [], $before->lists[$field] ?? []);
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
            $this->list($list, $stored->id)->clear();
        }

        $sql = "DELETE FROM {$this->table} WHERE id = ? AND version = ?";
        $this->refuseStale($this->transaction->execute($sql, $stored->id, $version));
    }

    private function list(ListMapping $list, string $id): ListWriter
    {
        return new ListWriter($this->transaction, $list, $id);
    }

    private function refuseStale(int $lines): void
    {
        if ($lines === 0) {
            throw new StaleObject("A line of {$this->table} changed since it was read.", false);
        }
    }
}
