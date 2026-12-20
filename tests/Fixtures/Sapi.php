<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

/**
 * What the fake SAPI of `Overrides/sapi.php` received: the headers sent and the FrankenPHP requests served.
 */
final class Sapi
{
    /** @var list<array{string, bool, int}> each call of `header()`: line, replace and status code */
    public static array $headers = [];

    /** @var list<bool> what each `frankenphp_handle_request()` returns, in turn; then true */
    public static array $keepRunning = [];

    public static int $requests = 0;
}
