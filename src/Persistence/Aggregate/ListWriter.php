<?php

declare(strict_types=1);

namespace Orbel\Persistence\Aggregate;

use LogicException;
use Orbel\Persistence\Mapping\ListMapping;
use Orbel\Persistence\Transaction\Transaction;

/**
 * @internal
 * @phpstan-import-type Line from Snapshot
 */
final readonly class ListWriter
{
    /** @param string $id the one of the aggregate that holds the list */
    public function __construct(private Transaction $transaction, private ListMapping $list, private string $id) {}

    /**
     * @param list<Line> $items
     * @param list<Line> $before
     */
    public function change(array $items, array $before): void
    {
        if ($items === $before) {
            return;
        }

        if ($this->list->item->isEntity()) {
            $entities = new EntityWriter($this->transaction, $this->list, $this->id);
            $entities->change($this->lines($items), $this->lines($before));

            return;
        }

        $this->clear();
        $this->add($items);
    }

    /** @param list<Line> $items */
    public function add(array $items): void
    {
        new TableWriter($this->transaction, $this->list->table)->insert($this->lines($items));
    }

    public function clear(): void
    {
        $this->transaction->execute("DELETE FROM {$this->list->table} WHERE {$this->list->owner} = ?", $this->id);
    }

    /**
     * @param list<Line> $items
     * @return list<Line>
     */
    private function lines(array $items): array
    {
        if ($this->list->item->isEntity()) {
            $this->refuseTwice(array_column($items, 'id'));
        }

        $line = fn(array $item, int $position): array => [
            $this->list->owner => $this->id,
            'position' => $position,
            ...$item,
        ];

        return array_map($line, $items, array_keys($items));
    }

    /** @param list<bool|int|string|null> $ids */
    private function refuseTwice(array $ids): void
    {
        if (count(array_unique($ids, SORT_STRING)) !== count($ids)) {
            throw new LogicException("A list of {$this->list->table} holds the same identifier twice.");
        }
    }
}
