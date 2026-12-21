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

    #[Override]
    public function header(string $line, bool $replace = true, int $status = 0): void
    {
        header($line, $replace, $status);
    }
}
