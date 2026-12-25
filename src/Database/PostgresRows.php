<?php

declare(strict_types=1);

namespace Orbel\Database;

use Closure;
use PgSql\Result;

/**
 * The rows of PostgreSQL with the types of PHP: every value comes as a text. A `numeric`, which a float would round, a
 * date and any other type stay texts.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class PostgresRows
{
    private const int BOOLEAN = 16;

    private const int BYTES = 17;

    /** The numbers that PostgreSQL gives to `bigint`, `smallint`, `integer` and `oid`. */
    private const array INTEGERS = [20, 21, 23, 26];

    /** Those of `real` and `double precision`. */
    private const array FLOATS = [700, 701];

    /**
     * @return list<array<string, mixed>>
     */
    public static function of(Result $result): array
    {
        $readers = self::readers($result);
        $rows = [];

        // One by one: a second list, of the texts, would double the memory of a large answer.
        while (($row = pg_fetch_assoc($result)) !== false) {
            foreach ($readers as $column => $read) {
                $text = $row[$column] ?? null;
                $row[$column] = is_string($text) ? $read($text) : null;
            }

            $rows[] = $row;
        }

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    /**
     * How to read each column that is no text, by name.
     *
     * @return array<string, Closure(string): mixed>
     */
    private static function readers(Result $result): array
    {
        $readers = [];

        for ($position = 0, $count = pg_num_fields($result); $position < $count; ++$position) {
            $readers[pg_field_name($result, $position)] = self::reader((int) pg_field_type_oid($result, $position));
        }

        return array_filter($readers);
    }

    /**
     * @return (Closure(string): mixed)|null
     */
    private static function reader(int $type): ?Closure
    {
        return match (true) {
            in_array($type, self::INTEGERS, true) => static fn(string $text): int => (int) $text,
            $type === self::BOOLEAN => static fn(string $text): bool => $text === 't',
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
