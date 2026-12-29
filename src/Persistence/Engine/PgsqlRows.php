<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Closure;
use PgSql\Result as Answer;

/**
 * PostgreSQL sends only texts, with the number of their type.
 *
 * @internal
 */
final class PgsqlRows
{
    private const int BOOLEAN = 16;

    private const int BYTES = 17;

    private const array INTEGERS = [20, 21, 23, 26];

    private const array FLOATS = [700, 701];

    public static function of(Answer $answer): Result
    {
        $readers = self::readers($answer);
        $rows = pg_fetch_all($answer);

        foreach ($readers as $column => $read) {
            foreach ($rows as $position => $row) {
                $text = $row[$column] ?? null;
                $rows[$position][$column] = is_string($text) ? $read($text) : null;
            }
        }

        return new Result(array_values($rows), pg_affected_rows($answer));
    }

    /** @return array<string, Closure(string): (bool|float|int|string)> for the columns that are not a text */
    private static function readers(Answer $answer): array
    {
        $readers = [];

        for ($position = 0; $position < pg_num_fields($answer); ++$position) {
            $readers[pg_field_name($answer, $position)] = self::reader((int) pg_field_type_oid($answer, $position));
        }

        return array_filter($readers);
    }

    /** @return ?Closure(string): (bool|float|int|string) */
    private static function reader(int $type): ?Closure
    {
        return match (true) {
            $type === self::BOOLEAN => static fn(string $text): bool => $text === 't',
            in_array($type, self::INTEGERS, true) => static fn(string $text): int => (int) $text,
            in_array($type, self::FLOATS, true) => self::float(...),
            $type === self::BYTES => pg_unescape_bytea(...),
            default => null,
        };
    }

    private static function float(string $text): float
    {
        return match ($text) {
            'Infinity' => INF,
            '-Infinity' => -INF,
            'NaN' => NAN,
            default => (float) $text,
        };
    }
}
