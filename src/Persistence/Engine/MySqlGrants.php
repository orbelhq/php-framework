<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

/** @internal */
final class MySqlGrants
{
    private const array ANY_LETTER = ['\\_' => '_', '\\%' => '%', '_' => '?', '%' => '*'];

    /** @param list<string> $grants the answer of `SHOW GRANTS`, which knows the roles that are in use */
    public static function canDropTables(array $grants, string $database): bool
    {
        return array_any($grants, static fn(string $grant): bool => self::givesDrop($grant, $database));
    }

    private static function givesDrop(string $grant, string $database): bool
    {
        if (preg_match('/\AGRANT (.+?) ON (\*|`(?:[^`]|``)+`)\.\S+ TO /', $grant, $part) !== 1) {
            return false;
        }

        $isHere = $part[2] === '*' || fnmatch(strtr(trim($part[2], '`'), self::ANY_LETTER), $database);

        return $isHere && array_intersect(['DROP', 'ALL PRIVILEGES'], explode(', ', $part[1])) !== [];
    }
}
