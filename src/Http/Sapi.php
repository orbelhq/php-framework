<?php

declare(strict_types=1);

namespace Orbel\Http;

/**
 * The headers of the server API that sends the response: FrankenPHP, PHP-FPM or the built-in server.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
interface Sapi
{
    public function removeHeader(string $name): void;

    /**
     * Sends a header line; a status line with `$replace` and the status code.
     *
     * @psalm-taint-sink header $line
     */
    public function header(string $line, bool $replace = true, int $status = 0): void;
}
