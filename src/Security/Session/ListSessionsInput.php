<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use Orbel\Application\PageRequest;

/** @internal */
final class ListSessionsInput
{
    public PageRequest $page;

    public string $authorization;
}
