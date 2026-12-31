<?php

declare(strict_types=1);

namespace Payments\Users\Application;

use Orbel\Application\Caller;
use Orbel\Security\Sessions;
use Payments\Users\Domain\UserId;

final readonly class EndSessions
{
    public function __construct(private Sessions $sessions) {}

    public function run(Caller $caller, UserId $userId): void
    {
        $this->sessions->endAll($userId->value);
    }
}
