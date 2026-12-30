<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\Application;

use Orbel\Application\Caller;
use Orbel\Security\NewSession;
use Orbel\Security\Sessions;

final readonly class SignInWithStaffBadge
{
    public function __construct(private Sessions $sessions) {}

    public function run(Caller $caller, SignInInput $input): NewSession
    {
        return $this->sessions->start($caller, $input->userId);
    }
}
