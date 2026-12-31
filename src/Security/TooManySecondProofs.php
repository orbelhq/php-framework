<?php

declare(strict_types=1);

namespace Orbel\Security;

use RuntimeException;

/** @internal */
final class TooManySecondProofs extends RuntimeException
{
    public function __construct(public readonly int $secondsLeft)
    {
        parent::__construct('Too many codes on this account. Wait, then try again.');
    }
}
