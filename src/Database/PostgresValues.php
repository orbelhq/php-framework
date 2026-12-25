<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use InvalidArgumentException;
use Stringable;

/**
 * The places of the values in a statement, `?` or `:name`, written `$1`, `$2` as PostgreSQL reads them. A name written
 * several times is one value. `??` is the operator `?` of PostgreSQL, in a statement whose values have no name.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class PostgresValues
{
    /**
     * What is never a place: a text, with its escapes after an `E`, a quoted name, a text between two `$tag$`, a
     * comment, which may hold another one, and a cast.
     */
    private const string SKIPPED = <<<'REGEX'
        (?:(?<![\w$])[eE]'(?:[^'\\]++|\\.|'')*+'|'[^']*+'|"[^"]*+"
        |(?<![\w$])\$((?:[a-zA-Z_\x80-\xff][\w\x80-\xff]*+)?)\$(?:[^$]++|\$(?!\g{-1}\$))*+\$\g{-1}\$
        |(?<comment>/\*(?:[^*/]++|\*(?!/)|/(?!\*)|(?&comment))*+\*/)|--[^\n]*+|::)(*SKIP)(*FAIL)
        REGEX;

    private const string PLACE = '~' . self::SKIPPED . '|\?\??~sx';

    private const string NAME = '~' . self::SKIPPED . '|:(?<name>[a-zA-Z_]\w*+)~sx';

    /**
     * The statement as PostgreSQL reads it, and its values in the order of their numbers.
     *
     * @param array<array-key, mixed> $values
     *
     * @return array{string, list<string|null>}
     *
     * @throws PostgresError when a place has no value, or a value no place
     */
    public static function numbered(string $sql, array $values): array
    {
        [$sql, $values] = array_is_list($values) ? self::byPlace($sql, $values) : self::byName($sql, $values);

        return [self::whole($sql), array_map(self::text(...), $values)];
    }

    /**
     * The same text, which PHP would end at its first NUL byte without a word.
     *
     * @throws PostgresError when it has one
     */
    public static function whole(string $text): string
    {
        return str_contains($text, "\0")
            ? throw new PostgresError('22021', 'PostgreSQL has no text with a NUL byte.')
            : $text;
    }

    /**
     * @param list<mixed> $values
     *
     * @return array{string, list<mixed>}
     */
    private static function byPlace(string $sql, array $values): array
    {
        $count = 0;
        $numbered = self::replaced($sql, self::PLACE, static function (array $found) use (&$count): string {
            return $found[0] === '??' ? '?' : '$' . ++$count;
        });

        return $count === count($values) ? [$numbered, $values] : throw self::mismatch();
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array{string, list<mixed>}
     */
    private static function byName(string $sql, array $values): array
    {
        $byName = [];

        foreach ($values as $name => $value) {
            $byName[ltrim((string) $name, ':')] = $value;
        }

        $numbers = [];
        $numbered = self::replaced($sql, self::NAME, static function (array $found) use (&$numbers): string {
            return '$' . ($numbers[$found['name']] ??= count($numbers) + 1);
        });
        $isMet = count($numbers) === count($byName) && array_diff_key($numbers, $byName) === [];

        return $isMet
            ? [$numbered, array_map(static fn(string $name): mixed => $byName[$name], array_keys($numbers))]
            : throw self::mismatch();
    }

    /**
     * PHP would send an empty text for an object that is none, and `Array` for an array.
     */
    private static function text(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_scalar($value), $value instanceof Stringable => self::whole((string) $value),
            default => throw new InvalidArgumentException(
                sprintf('A statement takes no value of the type %s: give a text.', get_debug_type($value)),
            ),
        };
    }

    /**
     * @param Closure(array<string>): string $number what takes the place
     *
     * @throws PostgresError when comments hold too many others for PHP to follow
     */
    private static function replaced(string $sql, string $place, Closure $number): string
    {
        return preg_replace_callback($place, $number, $sql)
            ?? throw new PostgresError('54001', 'The statement cannot be read: ' . preg_last_error_msg());
    }

    private static function mismatch(): PostgresError
    {
        return new PostgresError('HY093', 'The values are not those that the statement names.');
    }
}
