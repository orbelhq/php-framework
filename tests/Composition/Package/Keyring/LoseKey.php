<?php

declare(strict_types=1);

namespace Orbel\Tests\Composition\Package\Keyring;

use Orbel\Application\Caller;
use Orbel\Persistence\Aggregate\Outbox;
use Orbel\Security\Sessions;

final readonly class LoseKey
{
    public function __construct(private Outbox $outbox, private Sessions $sessions) {}

    public function run(Caller $caller, string $userId): void
    {
        $this->sessions->endAll($userId);
        $lost = new KeyLost($userId);
        $this->outbox->add("door_keys {$lost->userId}", [$lost]);
    }
}
