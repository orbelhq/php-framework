<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;
use Override;

/**
 * Locks shared by every worker of the machine, such as those of the cache files: 256 lock files, chosen by the first
 * two hexadecimal digits of a name, such as the hash that names a cache file, so two names rarely wait for each
 * other. A lock is not reentrant: work under a lock never takes another lock of the same folder.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Locks implements Lock
{
    /** The hexadecimal digits of a name that name its lock. */
    private const int STRIPE_LENGTH = 2;

    public function __construct(private string $directory) {}

    /**
     * Runs the work under the lock of the name: a hash that starts with hexadecimal digits, or the path of a file
     * whose name does.
     *
     * @template R
     *
     * @param Closure(): R $work
     *
     * @return R
     *
     * @throws FilesystemException when the lock cannot be taken
     */
    #[Override]
    public function hold(string $name, Closure $work): mixed
    {
        Folders::create($this->directory, Folders::PRIVATE_FOLDER);
        $stripe = substr(basename($name), 0, self::STRIPE_LENGTH);
        $lock = Files::open(sprintf('%s/%s.lock', $this->directory, $stripe), Files::PRIVATE_FILE);

        try {
            $lock->lock(LOCK_EX);

            return $work();
        } finally {
            $lock->close();
        }
    }
}
