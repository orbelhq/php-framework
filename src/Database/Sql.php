<?php

declare(strict_types=1);

namespace Orbel\Database;

/**
 * Parts of SQL statements, with each column checked by {@see Database::identifier()} and each value bound.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Sql
{
    /**
     * The columns and values of an `INSERT`: a row of only default values has no column, which MySQL writes
     * `() VALUES ()` and the others `DEFAULT VALUES`.
     *
     * @param list<string> $columns
     */
    public static function inserted(array $columns, mixed $driver): string
    {
        if ($columns === []) {
            return $driver === 'mysql' ? '() VALUES ()' : 'DEFAULT VALUES';
        }

        $placeholders = implode(', ', array_fill_keys($columns, '?'));
        $names = implode(', ', array_map(Database::identifier(...), $columns));

        return sprintf('(%s) VALUES (%s)', $names, $placeholders);
    }

    /**
     * @param array<string, mixed> $where
     *
     * @return array{string, list<mixed>}
     */
    public static function where(array $where): array
    {
        if ($where === []) {
            return ['', []];
        }

        return [' WHERE ' . implode(' AND ', self::equals(array_keys($where))), array_values($where)];
    }

    /**
     * `column = ?` for each column, to assign or to compare a bound value.
     *
     * @param list<string> $columns
     *
     * @return list<string>
     */
    public static function equals(array $columns): array
    {
        return array_map(static fn(string $column): string => Database::identifier($column) . ' = ?', $columns);
    }
}
