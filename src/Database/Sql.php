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
    public static function inserted(array $columns, string $driver): string
    {
        if ($columns === []) {
            return $driver === 'mysql' ? '() VALUES ()' : 'DEFAULT VALUES';
        }

        $placeholders = implode(', ', array_fill_keys($columns, '?'));
        $names = implode(', ', array_map(Database::identifier(...), $columns));

        return sprintf('(%s) VALUES (%s)', $names, $placeholders);
    }

    /**
     * The end of a `SELECT` that locks its rows until the transaction ends. On PostgreSQL, it is the lock that an
     * `UPDATE` of columns other than the key takes, which still lets another transaction insert a row that refers to
     * them. SQLite has no such lock and
     * needs none: the transaction of Connection::writing() holds the write lock of the whole database there.
     */
    public static function forUpdate(string $driver): string
    {
        return match ($driver) {
            'sqlite' => '',
            'pgsql' => ' FOR NO KEY UPDATE',
            default => ' FOR UPDATE',
        };
    }

    /**
     * `column = ?` for each value, and `column IS NULL` for null, which `=` never matches.
     *
     * @param array<string, mixed> $where
     *
     * @return array{string, list<mixed>}
     */
    public static function where(array $where): array
    {
        if ($where === []) {
            return ['', []];
        }

        $conditions = array_map(self::condition(...), array_keys($where), $where);
        $bound = array_filter($where, static fn(mixed $value): bool => $value !== null);

        return [' WHERE ' . implode(' AND ', $conditions), array_values($bound)];
    }

    private static function condition(string $column, mixed $value): string
    {
        return Database::identifier($column) . ($value === null ? ' IS NULL' : ' = ?');
    }

    /**
     * `column = ?` for each column, to assign a bound value.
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
