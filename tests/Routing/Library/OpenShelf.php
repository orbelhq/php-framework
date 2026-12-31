<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Desk\Badges\Application\SignInWithBadgeInput;
use Orbel\Application\Caller;
use Orbel\Security\NewSession;
use Orbel\Security\NextStep;
use Orbel\Security\Sessions;
use Orbel\Security\SessionStart;

final readonly class OpenShelf
{
    public function __construct(private Sessions $sessions) {}

    public function run(Caller $caller, SignInWithBadgeInput $input): NewSession|NextStep
    {
        return $this->sessions->start($caller, new SessionStart($input->badge));
    }
}
