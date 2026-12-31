<?php

declare(strict_types=1);

namespace Accounts\Users\Application;

use Orbel\Application\Caller;
use Orbel\Security\NewSession;
use Orbel\Security\NextStep;
use Orbel\Security\Password;
use Orbel\Security\Sessions;
use Orbel\Security\SessionStart;
use Orbel\Security\WrongCredentials;

final readonly class SignIn
{
    public function __construct(private PasswordHolders $users, private Sessions $sessions) {}

    public function run(Caller $caller, SignInInput $input): NewSession|NextStep
    {
        $user = $this->users->find($input->email);

        if (!Password::verify($input->password, $user?->passwordHash)) {
            throw new WrongCredentials();
        }

        return $this->sessions->start($caller, new SessionStart($user->id, $input->deviceName));
    }
}
