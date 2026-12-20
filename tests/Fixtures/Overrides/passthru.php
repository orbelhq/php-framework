<?php

declare(strict_types=1);

/*
 * `passthru()` of `Orbel\Console` records the command instead of running it, for a test in its own process that
 * must not start a server: PHP calls a function of the current namespace before the global one.
 */

namespace Orbel\Console;

use Orbel\Tests\Fixtures\Sapi;

function passthru(string $command, mixed &$resultCode = null): ?false
{
    Sapi::$commands[] = $command;
    $resultCode = 0;

    return null;
}
