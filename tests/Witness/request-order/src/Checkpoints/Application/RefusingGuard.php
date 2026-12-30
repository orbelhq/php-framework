<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\Application;

use Orbel\Application\Caller;
use Orbel\Security\Guard;
use Override;

final readonly class RefusingGuard implements Guard
{
    #[Override]
    public function allows(Caller $caller): bool
    {
        Checkpoint::pass('RefusingGuard');

        return false;
    }
}
