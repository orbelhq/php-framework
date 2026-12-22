<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use RuntimeException;

/**
 * Runs work that no other holder of the same name runs at the same time. The container gives {@see Locks}, shared by
 * the workers of one machine; servers that share no storage folder register a lock that they all reach, such as one
 * of their database, under this interface in `bootstrap/app.php`.
 */
interface Lock
{
    /**
     * Waits for the lock of the name, runs the work, then releases the lock, whatever the work gives or throws. The
     * name is a hash of 32 hexadecimal digits; the work is the whole conditional write, its `GET` included, which may
     * use the database: a lock held by an open transaction would hold the statements of the work too.
     *
     * @template R
     *
     * @param Closure(): R $work
     *
     * @return R
     *
     * @throws RuntimeException when the lock cannot be taken: the work did not run
     */
    public function hold(string $name, Closure $work): mixed;
}
