<?php

declare(strict_types=1);

namespace RequestOrder\Checkpoints\Application;

use Orbel\Application\Caller;
use Orbel\Security\Guard;
use Override;

final readonly class FirstGuard implements Guard
{
    #[Override]
    public function allows(Caller $caller): bool
    {
        Checkpoint::pass('FirstGuard');

        return true;
    }
}
