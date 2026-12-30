<?php

declare(strict_types=1);

namespace Orbel\Security;

use RuntimeException;

/** Say the same for an unknown email and for a wrong password. */
final class WrongCredentials extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('These credentials are not right.');
    }
}
