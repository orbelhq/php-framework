<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\Application;

use Orbel\Application\Caller;
use Orbel\Security\Sessions;
use Orbel\Security\SessionStart;

/** Its name is not the one of a sign in, so the core refuses to open a session. */
final readonly class EnterWithBadge
{
    public function __construct(private Sessions $sessions) {}

    public function run(Caller $caller, SignInInput $input): void
    {
        $this->sessions->start($caller, new SessionStart($input->userId));
    }
}
