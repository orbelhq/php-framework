<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

use Orbel\Application\Caller;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\Limits\Counter;
use Orbel\Security\Limits\Limit;
use Orbel\Security\Limits\TooManyRequests;
use Orbel\Security\SignIn\SecondProofs;

/** What a package does before somebody adds a first second proof. */
final readonly class AddSecondKey
{
    public function __construct(
        private Transaction $transaction,
        private Counter $counter,
        private SecondProofs $secondProofs,
    ) {}

    public function run(Caller $caller, AddSecondKeyInput $input): void
    {
        $quota = $this->counter->count(Limit::read('1 per hour', ['key']), 'second key', $caller->now);

        if ($quota->isExceeded()) {
            throw new TooManyRequests('One key was added already.', $quota->secondsLeft);
        }

        $this->transaction->run(function () use ($caller, $input): void {
            $userId = $this->secondProofs->userWhoEnrolls($input->mfaToken, '', $caller->now);
            $this->transaction->execute('INSERT INTO door_keys (code, user_id) VALUES (?, ?)', $input->code, $userId);
        });
    }
}
