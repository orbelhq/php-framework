<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

/**
 * What checks the second proof of a user. The core keeps the sign in that waits, counts the tries and opens the
 * session (J31).
 *
 * @internal
 */
interface SecondStep
{
    /** @return bool whether this user already has what gives the codes */
    public function isReady(string $userId): bool;

    /** Inside of the transaction that opens the session: a code serves once (J42). */
    public function accepts(string $userId, string $code): bool;
}
