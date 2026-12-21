<?php

declare(strict_types=1);

namespace Orbel\Filesystem;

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
     * The files of the folder and of its subfolders, by path from the folder, in the order of their names; a link
     * to a folder is not followed.
     *
     * @return list<string>
     *
     * @throws FilesystemException when a folder cannot be listed
     */
    public static function files(string $path): array
    {
        $filesOf = static fn(string $name): array => self::filesOf($path, $name);

        return array_merge(...array_map($filesOf, self::names($path)));
    }

    /**
     * @return list<string> the file of this name, or the files of the folder of this name, by path from the parent
     *
     * @throws FilesystemException when a folder cannot be listed
     */
    private static function filesOf(string $parent, string $name): array
    {
        $path = $parent . '/' . $name;
        $inFolder = static fn(string $file): string => $name . '/' . $file;

        return match (true) {
            is_file($path) => [$name],
            self::isFolder($path) => array_map($inFolder, self::files($path)),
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
