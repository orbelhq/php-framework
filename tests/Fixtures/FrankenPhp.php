<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

/**
 * What the `frankenphp_handle_request()` of `frankenphp-worker.php` served, and what it answers.
 */
final class FrankenPhp
{
    /** @var list<bool> what each request returns, in turn; then true */
    public static array $keepRunning = [];

    public static int $requests = 0;
}
