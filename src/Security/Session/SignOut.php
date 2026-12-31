<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use Orbel\Application\Caller;
use Orbel\Persistence\Transaction\Transaction;

/** @internal */
final readonly class SignOut
{
    public function __construct(private SessionStore $sessions, private Transaction $transaction) {}

    public function run(Caller $caller, SignOutInput $input): void
    {
        $this->sessions->remove((string) BearerToken::in($input->authorization)?->hash);
        $this->transaction->afterCommit(static fn() => SessionLog::ended($caller));
    }
}
