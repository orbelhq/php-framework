<?php

declare(strict_types=1);

namespace Orbel\Foundation;

use Closure;

/**
 * Whether PHP serves a request: when it ends then, the client has no answer.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class OpenRequest
{
    public private(set) bool $isOpen = false;

    /**
     * A work that ends PHP leaves the request open: an `exit()` runs no `finally`.
     *
     * @param Closure(): void $serve
     */
    public function during(Closure $serve): void
    {
        $this->isOpen = true;

        try {
            $serve();
        } finally {
            $this->isOpen = false;
        }
    }
}
