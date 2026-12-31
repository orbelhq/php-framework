<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

use Orbel\Application\Caller;
use Orbel\Persistence\Transaction\Transaction;

final readonly class ForgetKey
{
    public function __construct(private Transaction $transaction) {}

    public function run(Caller $caller, string $userId): void
    {
        $this->transaction->execute('DELETE FROM door_keys WHERE user_id = ?', $userId);
    }
}
