<?php

declare(strict_types=1);

namespace Orbel\Database;

/**
 * A PHP that was built without any extension, for what the namespace asks.
 */
function extension_loaded(string $extension): bool
{
    return $extension === '';
}
