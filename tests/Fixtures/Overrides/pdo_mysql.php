<?php

declare(strict_types=1);

/*
 * A PHP without pdo_mysql for `Orbel\Database`, for a test in its own process: PHP calls a function of the current
 * namespace before the global one.
 */

namespace Orbel\Database;

function class_exists(string $class, bool $autoload = true): bool
{
    return false;
}
