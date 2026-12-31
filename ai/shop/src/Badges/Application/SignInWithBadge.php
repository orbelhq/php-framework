<?php

declare(strict_types=1);

namespace App\Badges\Application;

use Orbel\Application\Caller;
use Orbel\Security\NewSession;
use Orbel\Security\NextStep;
use Orbel\Security\Sessions;
use Orbel\Security\SessionStart;
use Orbel\Security\WrongCredentials;

final readonly class SignInWithBadge
{
    public function __construct(
        private BadgeQueries $badges,
        private UserGateway $users,
        private Sessions $sessions,
    ) {}

    public function run(Caller $caller, SignInWithBadgeInput $input): NewSession|NextStep
    {
        $owners = $this->badges->listOwners($caller, hash('sha256', $input->badge));

        if ($owners === [] || !$this->users->canSignIn($owners[0]->userId)) {
            throw new WrongCredentials();
        }

        return $this->sessions->start($caller, new SessionStart($owners[0]->userId, $input->deviceName));
    }
}
