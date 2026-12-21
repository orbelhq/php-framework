<?php

declare(strict_types=1);

/*
 * A fake SAPI for the tests that run in their own process: `header()` and `header_remove()` called from
 * `Orbel\Http`, and the `frankenphp_handle_request()` of a FrankenPHP worker. PHP calls a function of the current
 * namespace before the global one.
 */

namespace Orbel\Http {
    use Orbel\Tests\Fixtures\Sapi;

    function header(string $header, bool $replace = true, int $responseCode = 0): void
    {
        Sapi::$headers[] = [$header, $replace, $responseCode];
    }

    function header_remove(string $name): void
    {
        Sapi::$removed[] = $name;
    }
}

namespace {
    use Orbel\Tests\Fixtures\Sapi;

    /**
     * @param callable(): void $handler
     */
    function frankenphp_handle_request(callable $handler): bool
    {
        ++Sapi::$requests;
        $handler();

        return array_shift(Sapi::$keepRunning) ?? true;
    }
}
