<?php

declare(strict_types=1);

namespace Orbel\Persistence;

/**
 * What a statement does, in one word that a label can hold (O19).
 *
 * @internal
 */
final class StatementName
{
    private const array KNOWN = [
        'SELECT', 'WITH', 'INSERT', 'UPDATE', 'DELETE', 'BEGIN', 'START', 'SET', 'COMMIT', 'CREATE', 'ALTER', 'DROP',
    ];

    public static function of(string $sql): string
    {
        $word = strtoupper(substr($sql, 0, strcspn($sql, " \n\t(;")));

        return in_array($word, self::KNOWN, true) ? $word : '_OTHER';
    }
}
