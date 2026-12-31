<?php

declare(strict_types=1);

namespace Bookshop\Buyers\Application;

use Orbel\Application\Caller;
use Orbel\Security\NewSession;
use Orbel\Security\NextStep;
use Orbel\Security\Sessions;
use Orbel\Security\SessionStart;

final readonly class SignIn
{
    public function __construct(private Sessions $sessions) {}

    public function run(Caller $caller, SignInInput $input): NewSession|NextStep
    {
        return $this->sessions->start($caller, new SessionStart(
            $input->name,
            newPasswordHash: $input->newPassword === null ? null : strrev($input->newPassword),
        ));
    }
}
