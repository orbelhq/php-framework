<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use DateTimeImmutable;

/** @internal */
interface OpenSessions
{
    /** @return list<string> the hashes of the tokens of this user, SESSIONS_PER_USER at most */
    public function openOf(string $userId, DateTimeImmutable $now): array;
}
