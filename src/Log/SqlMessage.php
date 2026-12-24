<?php

declare(strict_types=1);

namespace Orbel\Log;

/**
 * What a database says of an error, without the values that it quotes, such as the email address that another row has:
 * a log is read by more people than the table. The names of the constraints and of the columns stay.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class SqlMessage
{
    private const string MASK = '[hidden]';

    /** Each part of a message that holds a value, between what stays before and after it. */
    private const array VALUES = [
        // PostgreSQL gives the row, or the values bound, on lines of their own, whose titles are in its language.
        '/(\n(?!HINT)[^\s\d:]+ ?: ).*()/s',
        // PostgreSQL quotes a value that is not of its type; the states 22xxx speak of values alone.
        '/(SQLSTATE\[22\w{3}\].*?)(?:".*"|«.*»)()/s',
        // MySQL
        '/(Duplicate entry )\'.*\'( for key )/s',
        '/(incorrect [\w ]+ value: )\'.*\'( for |\z)/is',
        '/(value is out of range in )\'.*\'()/s',
    ];

    /**
     * A message that no database wrote stays as it is.
     */
    public static function masked(string $message): string
    {
        return str_contains($message, 'SQLSTATE[')
            ? preg_replace(self::VALUES, '$1' . self::MASK . '$2', $message) ?? self::MASK
            : $message;
    }
}
