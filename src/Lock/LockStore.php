<?php

declare(strict_types=1);

namespace Orbel\Lock;

/** @internal */
interface LockStore
{
    /** @throws LockTaken at once: nobody waits for it */
    public function take(string $name, string $owner, int $seconds): void;

    /** Only its owner does it: when the work was longer than the lock, another one can have it now. */
    public function release(string $name, string $owner): void;
}
