<?php

declare(strict_types=1);

namespace Orbel\Security;

use Orbel\Application\Caller;

/** Says who can call a route: `->guard(TeamOnly::class)`. */
interface Guard
{
    public function allows(Caller $caller): bool;
}
