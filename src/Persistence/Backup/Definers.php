<?php

declare(strict_types=1);

namespace Orbel\Persistence\Backup;

use RuntimeException;

/**
 * A view of MySQL reads with the account that made it, its `DEFINER`, and the server of a restored copy may not know
 * this account. Without it, the view belongs to the account that restores.
 *
 * @internal
 */
final class Definers
{
    private const int CHARACTERS_AT_ONCE = 65_536;

    /** At the beginning of a line, where mysqldump never writes a value. */
    private const string DEFINER = '/\A(?:CREATE |\/\*!\d+ (?:CREATE\*\/ \/\*!\d+ )?)'
        . '\KDEFINER=`(?:[^`]|``)*+`@`(?:[^`]|``)*+`/';

    /** Writes spaces in their place: the copy can be much larger than the memory and the free disk. */
    public static function remove(string $copy): void
    {
        $opened = fopen($copy, 'r+');
        $file = $opened === false ? throw new RuntimeException("{$copy} cannot be changed.") : $opened;

        [$start, $isBeginning] = [0, true];

        for ($part = self::next($file); $part !== ''; $part = self::next($file)) {
            $definer = $isBeginning ? self::definer($part) : '';

            if ($definer !== '') {
                fseek($file, $start + (int) strpos($part, $definer));
                fwrite($file, str_repeat(' ', strlen($definer)));
                fseek($file, $start + strlen($part));
            }

            $start += strlen($part);
            $isBeginning = str_ends_with($part, "\n");
        }

        fclose($file);
    }

    /** @param resource $file */
    private static function next($file): string
    {
        return (string) fgets($file, self::CHARACTERS_AT_ONCE);
    }

    private static function definer(string $line): string
    {
        preg_match(self::DEFINER, $line, $found);

        return $found[0] ?? '';
    }
}
