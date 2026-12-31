<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use Orbel\Application\Caller;
use Orbel\Persistence\NotFound;
use Orbel\Persistence\Transaction\Transaction;

/** @internal */
final readonly class EndSession
{
    public function __construct(private SessionStore $sessions, private Transaction $transaction) {}

    public function run(Caller $caller, SessionId $sessionId): void
    {
        if (!$this->sessions->removeOne($caller->id, $sessionId)) {
            throw NotFound::of(SessionView::class);
        }

        $this->transaction->afterCommit(static fn() => SessionLog::ended($caller));
    }
}
