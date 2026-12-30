<?php

declare(strict_types=1);

namespace Orbel\Lock;

use LogicException;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\ReadSide;
use Orbel\Persistence\Transaction;

/** @internal */
final readonly class SqlLocks
{
    private const string TAKE_AGAIN = 'UPDATE locks SET owner = ?, ends_at = ? WHERE name = ? AND ends_at <= ?';

    private const string TAKE = 'INSERT INTO locks (name, owner, ends_at) VALUES (?, ?, ?)';

    public function __construct(private Transaction $transaction, private ReadSide $reads) {}

    /** @throws LockTaken at once: nobody waits for it */
    public function take(string $name, string $owner, int $seconds): void
    {
        $this->refuseOpenTransaction();
        $this->transaction->run(function () use ($name, $owner, $seconds): void {
            $now = $this->transaction->currentTime();
            $end = $now->modify("+{$seconds} seconds");
            $isTaken = $this->transaction->execute(self::TAKE_AGAIN, $owner, $end, $name, $now) === 0
                && !$this->transaction->insertOrIgnore(self::TAKE, $name, $owner, $end);

            if ($isTaken) {
                throw new LockTaken($name);
            }

            new OldRows('locks', 'name', 'ends_at')->removeBatch($this->transaction, $now);
        });
    }

    private function refuseOpenTransaction(): void
    {
        if ($this->transaction->isOpen) {
            throw new LogicException(
                'The other programs do not see a lock before the end of the transaction. '
                . 'Write ->outsideTransaction() on the route, then store with UnitOfWork (R3).',
            );
        }

        if ($this->reads->isOfOneMoment()) {
            throw new LogicException(
                '->repeatableRead() keeps one moment of the database, and taking a lock ends it. '
                . 'Take one of them away from the route (R3).',
            );
        }
    }

    /** Only its owner does it: when the work was longer than the lock, another one can have it now. */
    public function release(string $name, string $owner): void
    {
        $this->transaction->run(
            fn(): int => $this->transaction->execute('DELETE FROM locks WHERE name = ? AND owner = ?', $name, $owner),
        );
    }
}
