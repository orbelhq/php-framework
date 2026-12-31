<?php

declare(strict_types=1);

namespace Orbel\Persistence;

use Orbel\Persistence\Transaction\Transaction;
use Override;

/**
 * The lines of a table of the core that nobody needs any more (P21).
 *
 * @internal
 */
final readonly class OldRows implements Removable
{
    private const int AT_ONCE = 1_000;

    /**
     * @param string $time the column that says when a line ends
     * @param string $kept how long it stays after its end
     */
    public function __construct(
        private string $table,
        private string $key,
        private string $time,
        private string $kept = '0 seconds',
    ) {}

    #[Override]
    public function removeBatch(Transaction $transaction): bool
    {
        return $transaction->run(fn(): int => $this->remove($transaction)) === self::AT_ONCE;
    }

    private function remove(Transaction $transaction): int
    {
        $rows = $transaction->rowsForUpdateSkipLocked(
            "SELECT {$this->key} FROM {$this->table} WHERE {$this->time} <= ? ORDER BY {$this->time} LIMIT "
                . self::AT_ONCE,
            $transaction->currentTime()->modify("-{$this->kept}"),
        );

        if ($rows === []) {
            return 0;
        }

        $keys = array_map(fn(Row $row): string => $row->text($this->key), $rows);

        return $transaction->execute("DELETE FROM {$this->table} WHERE {$this->key} IN (?)", $keys);
    }
}
