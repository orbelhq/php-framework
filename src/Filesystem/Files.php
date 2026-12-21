<?php

declare(strict_types=1);

namespace Orbel\Filesystem;

use Closure;

/**
 * File operations that fail with an exception naming the file and the reason given by PHP, instead of a warning
 * and `false`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Files
{
    /** A file of `storage/` that only the user of the API reads: sessions, cache entries, rows, uploads. */
    public const int PRIVATE_FILE = 0o600;

    /**
     * Opens the file to read and write, as `fopen($path, 'c+')` does, and gives it this mode when it has another:
     * a new file has it before anything is written to it, and an older file is tightened.
     *
     * @throws FilesystemException when it cannot be opened or set to this mode, such as a file of another owner
     */
    public static function open(string $path, int $mode): OpenFile
    {
        $file = new OpenFile(self::attempt(static fn() => fopen($path, 'c+'), sprintf('open "%s"', $path)));

        if ($file->mode() !== $mode) {
            self::mode($path, $mode);
        }

        return $file;
    }

    /**
     * Opens the file to read it, or null when there is no such file.
     *
     * @throws FilesystemException when it exists and cannot be opened
     */
    public static function openToRead(string $path): ?OpenFile
    {
        $handle = self::whenItExists($path, static fn() => fopen($path, 'r'), sprintf('open "%s"', $path));

        return $handle === null ? null : new OpenFile($handle);
    }

    /**
     * The paths that match the pattern of `glob()`, such as `routes/v*.php`, sorted.
     *
     * @return list<string>
     *
     * @throws FilesystemException when the folder cannot be listed
     */
    public static function matching(string $pattern): array
    {
        return self::attempt(static fn(): array|false => glob($pattern), sprintf('list "%s"', $pattern));
    }

    /**
     * Writes the whole file; a new file takes the mode of the umask of the user.
     *
     * @throws FilesystemException when it cannot be written
     */
    public static function write(string $path, string $contents): void
    {
        self::attempt(static fn(): int|false => file_put_contents($path, $contents), sprintf('write "%s"', $path));
    }

    /**
     * Adds the contents at the end of the file, such as a line of a log.
     *
     * @throws FilesystemException when it cannot be written
     */
    public static function append(string $path, string $contents): void
    {
        $append = static fn(): int|false => file_put_contents($path, $contents, FILE_APPEND);
        self::attempt($append, sprintf('write "%s"', $path));
    }

    /**
     * Gives the file this mode, such as `0o600` for a file that only its owner reads.
     *
     * @throws FilesystemException when the mode cannot be set
     */
    public static function mode(string $path, int $mode): void
    {
        self::attempt(static fn(): bool => chmod($path, $mode), sprintf('set the mode of "%s"', $path));
    }

    /**
     * The contents of the file, or null when there is no such file.
     *
     * @throws FilesystemException when it exists and cannot be read
     */
    public static function read(string $path): ?string
    {
        return self::whenItExists(
            $path,
            static fn(): string|false => file_get_contents($path),
            sprintf('read "%s"', $path),
        );
    }

    /**
     * The contents of a file that must exist, such as a template or a migration.
     *
     * @throws FilesystemException when it is missing or cannot be read
     */
    public static function contents(string $path): string
    {
        return self::attempt(static fn(): string|false => file_get_contents($path), sprintf('read "%s"', $path));
    }

    /**
     * Replaces the file with these contents in one step: a reader sees the old file or the new one, never half of
     * it. The new file has this mode before anything is written to it.
     *
     * @throws FilesystemException when it cannot be written
     */
    public static function replace(string $path, string $contents, int $mode): void
    {
        $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $file = new OpenFile(self::attempt(static fn() => fopen($temporary, 'x'), sprintf('create "%s"', $temporary)));

        try {
            self::fill($file, $temporary, $contents, $mode);
            self::attempt(static fn(): bool => rename($temporary, $path), sprintf('replace "%s"', $path));
        } catch (FilesystemException $error) {
            self::discard($temporary, $error);
        }
    }

    /**
     * Gives the new file its mode before anything is written to it, then writes and closes it.
     *
     * @throws FilesystemException when it cannot be written
     */
    private static function fill(OpenFile $file, string $temporary, string $contents, int $mode): void
    {
        self::mode($temporary, $mode);
        $file->write($contents);
        $file->close();
    }

    /**
     * Deletes the temporary file of a replace that failed, then throws why it failed.
     *
     * @throws FilesystemException always
     */
    private static function discard(string $temporary, FilesystemException $error): never
    {
        try {
            self::remove($temporary);
        } finally {
            throw $error;
        }
    }

    /**
     * Copies the file to the target, creating the folders of the target, as a folder of the project.
     *
     * @throws FilesystemException when it cannot be copied
     */
    public static function copy(string $from, string $to): void
    {
        Folders::create(dirname($to), Folders::PROJECT_FOLDER);
        self::attempt(static fn(): bool => copy($from, $to), sprintf('copy "%s" to "%s"', $from, $to));
    }

    /**
     * Deletes the file; a file that another worker deleted first is not an error.
     *
     * @throws FilesystemException when it exists and cannot be deleted
     */
    public static function remove(string $path): void
    {
        try {
            self::attempt(static fn(): bool => unlink($path), sprintf('delete "%s"', $path));
        } catch (FilesystemException $error) {
            clearstatcache(true, $path);
            self::throwWhen(file_exists($path), $error);
        }
    }

    /**
     * Runs the operation on a file, or answers null when there is no such file, even when another worker deleted
     * it during the operation.
     *
     * @template T
     *
     * @param Closure(): (T|false) $operation
     *
     * @return T|null
     *
     * @throws FilesystemException when the file exists and the operation fails
     */
    private static function whenItExists(string $path, Closure $operation, string $action): mixed
    {
        if (!is_file($path)) {
            return null;
        }

        try {
            return self::attempt($operation, $action);
        } catch (FilesystemException $error) {
            clearstatcache(true, $path);
            self::throwWhen(is_file($path), $error);

            return null;
        }
    }

    /**
     * @throws FilesystemException the error, when the file is still there: it is not a file that another worker
     *                             deleted meanwhile
     */
    private static function throwWhen(bool $stillThere, FilesystemException $error): void
    {
        if ($stillThere) {
            throw $error;
        }
    }

    /**
     * @template T
     *
     * @param Closure(): (T|false) $operation
     * @param string $action what the operation does, such as `open "storage/data/users.json"`
     *
     * @return T
     *
     * @throws FilesystemException when the operation returns false; the reason is its last warning
     */
    public static function attempt(Closure $operation, string $action): mixed
    {
        $warning = '';
        set_error_handler(static function (int $level, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });

        try {
            $result = $operation();
        } finally {
            restore_error_handler();
        }

        return $result === false ? throw self::failure($action, $warning) : $result;
    }

    /**
     * @param string $warning the last warning of the operation, or nothing
     */
    private static function failure(string $action, string $warning): FilesystemException
    {
        return new FilesystemException(sprintf('Cannot %s: %s', $action, $warning === '' ? 'it failed' : $warning));
    }
}
