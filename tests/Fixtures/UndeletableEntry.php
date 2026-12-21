<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Closure;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use PHPUnit\Framework\TestCase;

/**
 * A damaged cache entry in a folder that its owner cannot write: a prune cannot delete it. The superuser deletes
 * any file: run the tests as another user, as the CI does.
 */
final class UndeletableEntry
{
    /**
     * Runs the test while the folder holds the entry, then makes the folder writable again.
     *
     * @template T
     *
     * @param Closure(string): T $test receives the path of the entry
     *
     * @return T
     */
    public static function in(string $folder, Closure $test): mixed
    {
        $entry = self::damaged($folder);

        try {
            return $test($entry);
        } finally {
            chmod($folder, 0o700);
        }
    }

    /**
     * Writes the damaged entry, then takes the write right of its folder away.
     */
    private static function damaged(string $folder): string
    {
        if (posix_geteuid() === 0) {
            TestCase::fail('Run the tests as a user other than root: the superuser deletes any file.');
        }

        $entry = $folder . '/damaged.cache';
        Folders::create($folder, Folders::PRIVATE_FOLDER);
        Files::write($entry, 'not an entry');
        chmod($folder, 0o500);

        return $entry;
    }
}
