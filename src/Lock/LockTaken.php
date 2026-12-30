<?php

declare(strict_types=1);

namespace Orbel\Lock;

use RuntimeException;

/** @internal */
final class LockTaken extends RuntimeException
{
    public function __construct(string $name)
    {
        parent::__construct("Another program does \"{$name}\" now.");
    }
}
