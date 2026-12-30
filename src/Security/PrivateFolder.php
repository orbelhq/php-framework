<?php

declare(strict_types=1);

namespace Orbel\Security;

use RuntimeException;
use SplFileObject;

/**
 * A folder for the files of the program, that nobody else on the machine can open or prepare.
 *
 * @internal
 */
final class PrivateFolder
{
    /** In the mode that `lstat` gives: the type of the file, and what the others can do. */
    private const int TYPE_AND_OTHERS = 0o170077;

    private const int FOLDER = 0o040000;

    private const int SECONDS = 1;

    public static function in(string $temporary): string
    {
        $user = self::user();
        $folder = "{$temporary}/orbel-{$user}";

        if (!is_dir($folder)) {
            self::create($folder);
        }

        if (!is_writable($folder) || !self::isOnlyFor($user, $folder)) {
            throw new RuntimeException(
                "{$folder} is not a private folder. Remove it, or give another temporary folder in TMPDIR (M3).",
            );
        }

        return $folder;
    }

    /** A link is refused too: its type is not the one of a folder. */
    private static function isOnlyFor(int $user, string $folder): bool
    {
        $found = lstat($folder);

        return $found !== false
            && $found['uid'] === $user
            && ($found['mode'] & self::TYPE_AND_OTHERS) === self::FOLDER;
    }

    /** Several threads and programs start together: one creates the folder, and the others find it. */
    private static function create(string $folder): void
    {
        $turn = new SplFileObject(__FILE__);
        $end = hrtime(true) + self::SECONDS * 1_000_000_000;

        while (!$turn->flock(LOCK_EX | LOCK_NB)) {
            if (hrtime(true) > $end) {
                throw new RuntimeException("Another program keeps {$folder} from being created (M3).");
            }

            usleep(1_000);
        }

        if (!is_dir($folder)) {
            mkdir($folder, 0o700);
        }
    }

    /** The number of the user of this program, without the extension posix. */
    private static function user(): int
    {
        $file = tmpfile();

        $found = $file === false ? false : fstat($file);

        return $found === false ? throw new RuntimeException('No temporary file can be created (M3).') : $found['uid'];
    }
}
