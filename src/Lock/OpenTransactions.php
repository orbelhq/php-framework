<?php

declare(strict_types=1);

namespace Orbel\Lock;

use LogicException;
use Orbel\Persistence\Connection\ReadSide;
use Orbel\Persistence\Transaction\Transaction;

/**
 * Where a lock would not do its work. Each store refuses the same ones, so that a project can change it.
 *
 * @internal
 */
final readonly class OpenTransactions
{
    public function __construct(private Transaction $transaction, private ReadSide $reads) {}

    public function refuse(): void
    {
        if ($this->transaction->isOpen) {
            throw new LogicException(
                'The other programs see what a transaction did only after its end, when the lock is free again. '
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
}
