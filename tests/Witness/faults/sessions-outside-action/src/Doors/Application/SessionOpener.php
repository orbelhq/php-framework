<?php

declare(strict_types=1);

namespace SessionsOutsideAction\Doors\Application;

use Orbel\Application\Caller;
use Orbel\Security\NewSession;
use Orbel\Security\Sessions;

final readonly class SessionOpener
{
    public function __construct(private Sessions $sessions) {}

    public function open(Caller $caller, string $userId): NewSession
    {
        return $this->sessions->start($caller, $userId);
    }
}
