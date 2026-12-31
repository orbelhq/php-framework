<?php

declare(strict_types=1);

namespace Orbel\Lock;

use Orbel\Persistence\OldRows;
use Orbel\Persistence\Transaction\Transaction;
use Override;

/** @internal */
final readonly class SqlLocks implements LockStore
{
    private const string TAKE_AGAIN = 'UPDATE locks SET owner = ?, ends_at = ? WHERE name = ? AND ends_at <= ?';

    private const string TAKE = 'INSERT INTO locks (name, owner, ends_at) VALUES (?, ?, ?)';

    public function __construct(private Transaction $transaction) {}

    public static function oldRows(): OldRows
    {
        return new OldRows('locks', 'name', 'ends_at');
    }

    #[Override]
    public function take(string $name, string $owner, int $seconds): void
    {
        $this->transaction->run(function () use ($name, $owner, $seconds): void {
            $now = $this->transaction->currentTime();
            $end = $now->modify("+{$seconds} seconds");
            $isTaken = $this->transaction->execute(self::TAKE_AGAIN, $owner, $end, $name, $now) === 0
                && !$this->transaction->insertOrIgnore(self::TAKE, $name, $owner, $end);

            if ($isTaken) {
                throw LockTaken::byAnother($name);
            }
        });
    }

    #[Override]
    public function release(string $name, string $owner): void
    {
        $this->transaction->run(
            fn(): int => $this->transaction->execute('DELETE FROM locks WHERE name = ? AND owner = ?', $name, $owner),
        );
    }
}
