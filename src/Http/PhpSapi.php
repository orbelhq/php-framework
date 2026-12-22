<?php

declare(strict_types=1);

namespace Orbel\Http;

use Override;

/**
 * The headers of the SAPI that runs PHP.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class PhpSapi implements Sapi
{
    #[Override]
    public function removeHeader(string $name): void
    {
        header_remove($name);
    }

    /**
     * Headers have left, or a body waits in an output buffer, which PHP sends with the headers of its response.
     */
    #[Override]
    public function started(): bool
    {
        return headers_sent() || (int) ob_get_length() > 0;
    }

    /**
     * Its result is not read: a value that the server locked, with `php_admin_value`, stays, and PHP adds it as before.
     */
    #[Override]
    public function noDefaultType(): void
    {
        ini_set('default_mimetype', '');
    }

    #[Override]
    public function status(string $line, int $code): void
    {
        header($line, true, $code);
    }

    #[Override]
    public function header(string $line): void
    {
        header($line, false);
    }
}
