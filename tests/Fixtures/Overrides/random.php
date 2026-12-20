<?php

declare(strict_types=1);

/*
 * Every draw of `random_int()` in `Orbel\Cache` gives the lowest value, for a test in its own process: PHP calls a
 * function of the current namespace before the global one.
 */

namespace Orbel\Cache;

function random_int(int $min, int $max): int
{
    return $min;
}
