<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use Orbel\Application\Caller;
use Orbel\Application\Page;

/** @internal */
interface SessionList
{
    /** @return Page<SessionView> the last opened first */
    public function page(Caller $caller, ListSessionsInput $input): Page;
}
