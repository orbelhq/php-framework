<?php

declare(strict_types=1);

namespace Orbel\Filesystem;

use Closure;
use Generator;

/**
 * Folder operations that fail with an exception naming the folder and the reason given by PHP, instead of a warning
 * and `false`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Folders
{
    /** A folder of `storage/` that only the user of the API opens. */
    public const int PRIVATE_FOLDER = 0o700;

    /** A folder of the project that a command creates; the umask of the user applies, as to the files. */
    public const int PROJECT_FOLDER = 0o777;

    /**
     * Creates the folder and its parents with this mode, unless it exists; another worker may create it at the
     * same time.
     *
     * @throws FilesystemException when it does not exist and cannot be created
     */
    public static function create(string $path, int $mode): void
    {
        // A folder that another worker created meanwhile is there too: mkdir() fails, is_dir() answers.
        $create = static fn(): bool => is_dir($path) || mkdir($path, $mode, true) || is_dir($path);
        Files::attempt($create, sprintf('create the folder "%s"', $path));
    }

    /**
     * Deletes the folder with everything in it, or the file or link; a missing path is not an error.
     *
     * @throws FilesystemException when something exists and cannot be deleted
     */
    public static function remove(string $path): void
    {
        if (!is_dir($path) || is_link($path)) {
            Files::remove($path);

            return;
        }

        self::removeFolder($path);
    }

    /**
     * @throws FilesystemException when something in it, or the folder, cannot be deleted
     */
    private static function removeFolder(string $path): void
    {
        foreach (self::names($path) as $name) {
            self::remove($path . '/' . $name);
        }

        Files::attempt(static fn(): bool => rmdir($path), sprintf('delete the folder "%s"', $path));
    }

    /**
     * The path of each name in the folder, `.` and `..` included, one at a time and in no order: a folder of any size
     * takes the same memory. A missing folder has none.
     *
     * @return Generator<int, string>
     *
     * @throws FilesystemException when the folder cannot be listed
     */
    public static function each(string $path): Generator
    {
        if (!is_dir($path)) {
            return;
        }

        $folder = Files::attempt(static fn() => opendir($path), sprintf('list "%s"', $path));

        try {
            while (($name = readdir($folder)) !== false) {
                yield $path . '/' . $name;
            }
        } finally {
            closedir($folder);
        }
    }

    /**
     * The files of the folder and of its subfolders, by path from the folder, in the order of their names; a link
     * to a folder is not followed.
     *
     * @param list<string> $leftOut names at the root of the folder, neither listed nor opened; a subfolder of the
     *                             same name is read
     *
     * @return list<string>
     *
     * @throws FilesystemException when a folder cannot be listed
     */
    public static function files(string $path, array $leftOut = []): array
    {
        return self::found($path, $leftOut, is_file(...));
    }

    /**
     * The links to a folder in the folder and in its subfolders, by path from the folder, in the order of their
     * names; a link is not followed.
     *
     * @param list<string> $leftOut names at the root of the folder, neither listed nor opened; a subfolder of the
     *                             same name is read
     *
     * @return list<string>
     *
     * @throws FilesystemException when a folder cannot be listed
     */
    public static function links(string $path, array $leftOut = []): array
    {
        return self::found($path, $leftOut, self::isFolderLink(...));
    }

    /**
     * @param list<string> $leftOut
     * @param Closure(string): bool $kept whether a path is listed rather than opened
     *
     * @return list<string>
     *
     * @throws FilesystemException when a folder cannot be listed
     */
    private static function found(string $path, array $leftOut, Closure $kept): array
    {
        $foundIn = static fn(string $name): array => self::foundIn($path . '/' . $name, $name, $kept);

        return array_merge(...array_map($foundIn, array_diff(self::names($path), $leftOut)));
    }

    /**
     * @param Closure(string): bool $kept
     *
     * @return list<string> the path of this name, or what its folder holds, by path from the parent
     *
     * @throws FilesystemException when a folder cannot be listed
     */
    private static function foundIn(string $path, string $name, Closure $kept): array
    {
        $inFolder = static fn(string $found): string => $name . '/' . $found;

        return match (true) {
            $kept($path) => [$name],
            self::isFolder($path) => array_map($inFolder, self::found($path, [], $kept)),
            default => [],
        };
    }

    /**
     * A folder that is not a link: a link to a folder is not followed.
     */
    private static function isFolder(string $path): bool
    {
        return is_dir($path) && !is_link($path);
    }

    private static function isFolderLink(string $path): bool
    {
        return is_dir($path) && is_link($path);
    }

    /**
     * @return array<int, string> the names in the folder, without `.` and `..`
     *
     * @throws FilesystemException when the folder cannot be listed
     */
    private static function names(string $path): array
    {
        $names = Files::attempt(static fn(): array|false => scandir($path), sprintf('list "%s"', $path));

        return array_diff($names, ['.', '..']);
    }
}
