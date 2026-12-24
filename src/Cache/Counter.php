<?php

declare(strict_types=1);

namespace Orbel\Cache;

use RuntimeException;

/**
 * Counts hits under a key for a window of seconds, exactly under concurrent requests. `Throttle` counts the requests of
 * a client with it. The cache of Orbel is one; a counter on Redis would use `INCR` and `EXPIRE`.
 */
interface Counter
{
    /**
     * Adds one to the count of the key (0 when there is none), keeps it for `$seconds` and returns it: 1 at least.
     *
     * @throws RuntimeException when the count cannot be stored
     */
    public function increment(string $key, int $seconds): int;
}
