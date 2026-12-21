<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

/**
 * What the fakes of `Overrides/` received: the headers sent, the FrankenPHP requests served and the commands that
 * `passthru()` would have run.
 */
final class Sapi
{
    /** @var list<array{string, bool, int}> each call of `header()`: line, replace and status code */
    public static array $headers = [];

    /** @var list<string> each header that `header_remove()` removed */
    public static array $removed = [];

    /** @var list<bool> what each `frankenphp_handle_request()` returns, in turn; then true */
    public static array $keepRunning = [];

    public static int $requests = 0;

    /** @var list<string> each command line given to `passthru()` */
    public static array $commands = [];
}
