<?php

declare(strict_types=1);

namespace Orbel\Security;

/** What the core asks of the domain of the users. One class of its infrastructure answers. */
interface UserProvider
{
    public function changePassword(string $userId, string $passwordHash): void;
}
