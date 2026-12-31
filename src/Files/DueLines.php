<?php

declare(strict_types=1);

namespace Orbel\Files;

use DateTimeImmutable;
use Orbel\Persistence\Row;
use Orbel\Persistence\Transaction\Transaction;

/**
 * The lines of a table whose time has come.
 *
 * @internal
 */
final readonly class DueLines
{
    public const int AT_ONCE = 100;

    public function __construct(private Transaction $transaction, private string $table, private string $time) {}

    /**
     * What the store refuses comes again in an hour, so that it never keeps the others waiting.
     *
     * @return list<string>
     */
    public function take(): array
    {
        return $this->transaction->run($this->takeOnce(...));
    }

    /** @param list<string> $ids nothing is wrong with these lines: the next cleaning takes them again */
    public function giveBack(array $ids): void
    {
        $this->transaction->run(fn() => $this->bringBack($ids, $this->transaction->currentTime()));
    }

    /** @return list<string> */
    private function takeOnce(): array
    {
        $now = $this->transaction->currentTime();
        $rows = $this->transaction->rowsForUpdateSkipLocked(
            "SELECT id FROM {$this->table} WHERE {$this->time} <= ? ORDER BY {$this->time} LIMIT " . self::AT_ONCE,
            $now,
        );
        $ids = array_map(static fn(Row $row): string => $row->text('id'), $rows);
        $this->bringBack($ids, $now->modify('+1 hour'));

        return $ids;
    }

    /** @param list<string> $ids */
    private function bringBack(array $ids, DateTimeImmutable $time): void
    {
        if ($ids !== []) {
            $this->transaction->execute("UPDATE {$this->table} SET {$this->time} = ? WHERE id IN (?)", $time, $ids);
        }
    }
}
