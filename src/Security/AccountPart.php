<?php

declare(strict_types=1);

namespace Orbel\Security;

/** What lets a user in without a session, such as a PIN or a badge. Each one is a class of an infrastructure. */
interface AccountPart
{
    /** `$sessions->endAll($userId)` calls it, in the same transaction. */
    public function revokeAll(string $userId): void;
}
