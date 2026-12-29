<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use RuntimeException;

/** @internal */
final class Checksum
{
    /** A comment for MySQL, and bytes after the end for SQLite and pg_restore, that do not read them. */
    private const string BEGINNING = '-- sha256 ';

    /** The 64 characters of the sum, and the end of the line. */
    private const int END = 65;

    public static function append(string $copy): void
    {
        file_put_contents($copy, self::BEGINNING . hash_file('sha256', $copy) . "\n", FILE_APPEND);
    }

    public static function check(string $copy): void
    {
        $size = self::contentSize($copy);
        $file = fopen($copy, 'r');

        if ($file === false || $size <= 0) {
            throw self::damaged($copy);
        }

        $content = hash_init('sha256');
        hash_update_stream($content, $file, $size);

        if (stream_get_contents($file) !== self::BEGINNING . hash_final($content) . "\n") {
            throw self::damaged($copy);
        }
    }

    /** @return bool whether everything before the sum is written */
    public static function copyContent(string $copy, string $destination): bool
    {
        $size = self::contentSize($copy);
        $from = fopen($copy, 'r');
        $to = fopen($destination, 'w');

        return $from !== false && $to !== false && stream_copy_to_stream($from, $to, $size) === $size && fclose($to);
    }

    private static function contentSize(string $copy): int
    {
        return (int) filesize($copy) - strlen(self::BEGINNING) - self::END;
    }

    private static function damaged(string $copy): RuntimeException
    {
        return new RuntimeException("{$copy} is damaged. Use another copy (G6).");
    }
}
