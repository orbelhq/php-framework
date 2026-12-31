<?php

declare(strict_types=1);

namespace Orbel\Security\Session;

use RuntimeException;

/**
 * Nobody can say who is signed in, so nobody is signed out (J14).
 *
 * @internal
 */
final class SessionsUnavailable extends RuntimeException
{
    /** In seconds. */
    public const int RETRY_AFTER = 5;
}
