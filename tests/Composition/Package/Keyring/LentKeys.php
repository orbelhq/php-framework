<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

use Orbel\Persistence\Aggregate\Outbox;
use Orbel\Security\AccountPart;
use Override;

final readonly class LentKeys implements AccountPart
{
    public function __construct(private Outbox $outbox) {}

    #[Override]
    public function revokeAll(string $userId): void
    {
        $this->outbox->add("door_keys {$userId}", [new KeyLost($userId)]);
    }
}
