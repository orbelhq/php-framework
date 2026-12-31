<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use DateTimeImmutable;

/** @internal */
interface SignedInUsers
{
    /** @return ?SignedInUser null when this session is over */
    public function find(string $tokenHash, DateTimeImmutable $now): ?SignedInUser;
}
