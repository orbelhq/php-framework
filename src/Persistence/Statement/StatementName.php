<?php

declare(strict_types=1);

namespace Orbel\Persistence\Statement;

/**
 * What a statement does, in one word that a label can hold (O19).
 *
 * @internal
 */
final class StatementName
{
    private const array KNOWN = [
        'SELECT', 'WITH', 'INSERT', 'UPDATE', 'DELETE', 'BEGIN', 'START', 'SET', 'COMMIT', 'ROLLBACK',
        'CREATE', 'ALTER', 'DROP', 'PRAGMA',
    ];

    public static function of(string $sql): string
    {
        if (str_ends_with($sql, '; COMMIT')) {
            return 'COMMIT';
        }

        $word = strtoupper(substr($sql, 0, strcspn($sql, " \n\t(;")));

        return in_array($word, self::KNOWN, true) ? $word : '_OTHER';
    }
}
