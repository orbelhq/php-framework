<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

use RuntimeException;

/** @internal */
final class AccountProtected extends RuntimeException
{
    public function __construct(public readonly int $secondsLeft)
    {
        parent::__construct(
            'Too many wrong passwords on this account. Sign in from a place where you already did, or wait.',
        );
    }
}
