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

    /** @var list<int> the requests whose body is cut short, from 1 */
    public static array $cutShort = [];

    public static int $requests = 0;
}
