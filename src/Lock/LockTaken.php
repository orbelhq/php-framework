<?php

declare(strict_types=1);

namespace Orbel\Lock;

use Orbel\Cache\RedisUnavailable;
use RuntimeException;

/** @internal */
final class LockTaken extends RuntimeException
{
    public static function byAnother(string $name): self
    {
        return new self("Another program does \"{$name}\" now.");
    }

    public static function unknown(string $name, RedisUnavailable $error): self
    {
        return new self("Nobody can say whether another program does \"{$name}\" now.", previous: $error);
    }
}
