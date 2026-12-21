<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;

/**
 * The locks of the cache files, shared by every worker of the machine: 256 lock files, chosen by the first two
 * hexadecimal digits of the name of a cache file, so two keys rarely wait for each other. A lock is not reentrant:
 * work under a lock never takes another.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Locks
{
    /** The hexadecimal digits of the name of a cache file that name its lock. */
    private const int NAME_LENGTH = 2;

    public function __construct(private string $directory) {}

    /**
     * Runs the work under the lock of the cache file.
     *
     * @template R
     *
     * @param Closure(): R $work
     *
     * @return R
     *
     * @throws FilesystemException when the lock cannot be taken
     */
    public function hold(string $file, Closure $work): mixed
    {
        Folders::create($this->directory, Folders::PRIVATE_FOLDER);
        $name = substr(basename($file), 0, self::NAME_LENGTH);
        $lock = Files::open(sprintf('%s/%s.lock', $this->directory, $name), Files::PRIVATE_FILE);

        try {
            $lock->lock(LOCK_EX);

            return $work();
        } finally {
            $lock->close();
        }
    }
}
