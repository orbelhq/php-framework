<?php

declare(strict_types=1);

namespace Orbel\Security;

use DateTimeImmutable;

/** @internal */
interface SignedInUsers
{
    /** @return string the identifier of the user, empty when this session is over */
    public function userId(string $tokenHash, DateTimeImmutable $now): string;
}
