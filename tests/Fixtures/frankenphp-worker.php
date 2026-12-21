<?php

declare(strict_types=1);

/*
 * The function that FrankenPHP defines in worker mode, for a test in its own process: PHP defines it nowhere else.
 */

use Orbel\Tests\Fixtures\FrankenPhp;

/**
 * @param callable(): void $handler
 */
function frankenphp_handle_request(callable $handler): bool
{
    ++FrankenPhp::$requests;
    $handler();

    return array_shift(FrankenPhp::$keepRunning) ?? true;
}
