<?php

declare(strict_types=1);

namespace Orbel\Files;

use Closure;
use Orbel\Persistence\Removable;
use Orbel\Persistence\Transaction\Transaction;
use Override;

/**
 * The files that an action removed, and those that a sudden stop left (B6).
 *
 * @internal
 */
final readonly class LostFiles implements Removable
{
    public function __construct(private StoredFiles $stored) {}

    #[Override]
    public function removeBatch(Transaction $transaction): bool
    {
        $files = new DueLines($transaction, 'stored_files', 'erase_at');
        $batches = new DueLines($transaction, 'file_batches', 'close_at');

        try {
            $removed = self::clean($files, $this->stored->erase(...));
        } finally {
            $abandoned = self::clean($batches, $this->stored->closeAbandoned(...));
        }

        return max($removed, $abandoned) === DueLines::AT_ONCE;
    }

    /**
     * @param Closure(list<string>): void $erase
     * @return int how many lines
     */
    private static function clean(DueLines $lines, Closure $erase): int
    {
        $due = $lines->take();

        try {
            $erase($due);
        } catch (FileStoreUnavailable $error) {
            $lines->giveBack($due);

            throw $error;
        }

        return count($due);
    }
}
