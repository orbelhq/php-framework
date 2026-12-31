<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

use Orbel\Persistence\Migration\Renewal;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\AccountPart;
use Override;

final readonly class DoorKeys implements AccountPart, Renewal
{
    public function __construct(private Transaction $transaction, private string $color) {}

    #[Override]
    public function revokeAll(string $userId): void
    {
        $this->transaction->execute('UPDATE door_keys SET is_revoked = ? WHERE user_id = ?', true, $userId);
    }

    #[Override]
    public function run(): void
    {
        $this->transaction->run(
            fn(): int => $this->transaction->execute('UPDATE door_keys SET color = ?', $this->color),
        );
    }
}
