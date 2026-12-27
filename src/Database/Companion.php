<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use Orbel\Filesystem\Files;

/**
 * A file beside the one of SQLite, which every process that writes in the database must open. It has the mode of the
 * database, and its owner when root creates it, as SQLite does for its log: a command of root would otherwise shut the
 * API out.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Companion
{
    /**
     * The path of the file, created when it is missing.
     *
     * @param Closure(string): bool $create creates the file of a path; false when it cannot, or when another process
     *                                      did meanwhile
     */
    public static function path(string $database, string $suffix, Closure $create): string
    {
        $path = $database . $suffix;

        if (!file_exists($path) && $create($path)) {
            self::share($path, $database);
        }

        return $path;
    }

    private static function share(string $path, string $database): void
    {
        Files::mode($path, (int) fileperms($database) & 0o777);

        // Only root gives a file away: for another user, who may share the database by its group, nothing changes.
        Files::attempt(
            static fn(): array => [
                chown($path, (int) fileowner($database)),
                chgrp($path, (int) filegroup($database)),
            ],
            sprintf('give "%s" to the owner of the database', $path),
        );
    }
}
