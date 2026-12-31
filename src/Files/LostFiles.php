<?php

declare(strict_types=1);

namespace Orbel\Files;

use Orbel\Persistence\Removable;
use Orbel\Persistence\Row;
use Orbel\Persistence\Transaction;
use Override;

/**
 * The files that an action removed, and those that a sudden stop left (B6).
 *
 * @internal
 */
final readonly class LostFiles implements Removable
{
    private const int AT_ONCE = 100;

    public function __construct(private StoredFiles $stored) {}

    #[Override]
    public function removeBatch(Transaction $transaction): bool
    {
        [$removed, $abandoned] = $transaction->run(static fn(): array => [
            self::take($transaction, 'stored_files', 'erase_at'),
            self::take($transaction, 'file_batches', 'close_at'),
        ]);
        $this->stored->erase($removed);
        $this->stored->closeAbandoned($abandoned);

        return max(count($removed), count($abandoned)) === self::AT_ONCE;
    }

    /**
     * What the store refuses comes again in an hour, so that it never keeps the others waiting.
     *
     * @return list<string> the lines whose time has come
     */
    private static function take(Transaction $transaction, string $table, string $time): array
    {
        $now = $transaction->currentTime();
        $rows = $transaction->rowsForUpdateSkipLocked(
            "SELECT id FROM {$table} WHERE {$time} <= ? ORDER BY {$time} LIMIT " . self::AT_ONCE,
            $now,
        );
        $ids = array_map(static fn(Row $row): string => $row->text('id'), $rows);

        if ($ids !== []) {
            $transaction->execute("UPDATE {$table} SET {$time} = ? WHERE id IN (?)", $now->modify('+1 hour'), $ids);
        }

        return $ids;
    }
}
