<?php

declare(strict_types=1);

namespace Orbel\Data;

use Orbel\Database\Database;
use Orbel\Domain\PageRequest;

/**
 * The SQL of one table. A name is always checked as a plain identifier, and a value always bound.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Rows
{
    public function __construct(public Database $database, public string $table) {}

    /**
     * The first row with these values, by id, held until the end of the transaction when `$hold` says why.
     *
     * @param array<string, mixed> $where
     *
     * @return array<string, mixed>|null
     */
    public function first(array $where, ?Hold $hold = null): ?array
    {
        [$condition, $values] = $this->where($where);
        $lock = $hold?->sql($this->database->driver()) ?? '';
        $sql = sprintf('SELECT * FROM %s%s ORDER BY id LIMIT 1%s', $this->name(), $condition, $lock);

        return $this->database->select($sql, $values)[0] ?? null;
    }

    /**
     * @param array<string, mixed> $where
     * @param string $sort a column, with `-` first for descending
     *
     * @return list<array<string, mixed>>
     */
    public function page(array $where, string $sort, PageRequest $page): array
    {
        [$condition, $values] = $this->where($where);
        $order = $this->database->identifier(ltrim($sort, '-')) . (str_starts_with($sort, '-') ? ' DESC' : '');
        $select = sprintf('SELECT * FROM %s%s ORDER BY %s, id', $this->name(), $condition, $order);

        return $this->database->select(
            sprintf('%s LIMIT %d OFFSET %d', $select, $page->size, $page->offset()),
            $values,
        );
    }

    /**
     * @param array<string, mixed> $where
     */
    public function count(array $where): int
    {
        [$condition, $values] = $this->where($where);
        $sql = sprintf('SELECT COUNT(*) AS total FROM %s%s', $this->name(), $condition);

        return self::integer($this->database->select($sql, $values)[0]['total'] ?? 0);
    }

    /**
     * @param non-empty-list<int> $ids
     *
     * @return list<array<string, mixed>>
     */
    public function withIds(array $ids): array
    {
        // PHP checks no element of an array: a text among the ids would be SQL.
        $list = implode(', ', array_map(static fn(int $id): int => $id, $ids));

        return $this->database->select(sprintf('SELECT * FROM %s WHERE id IN (%s)', $this->name(), $list));
    }

    /**
     * Whether another row than `$id` has the value.
     */
    public function hasTaken(string $column, mixed $value, int $id): bool
    {
        $test = $this->database->identifier($column) . ' = ?';
        $sql = sprintf('SELECT 1 FROM %s WHERE %s AND id <> %d', $this->name(), $test, $id);

        return $value !== null && $this->database->select($sql, [$value]) !== [];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return int the id of the new row
     */
    public function insert(array $values): int
    {
        $isPostgres = $this->database->driver() === 'pgsql';
        $sql = sprintf('INSERT INTO %s %s', $this->name(), $this->inserted(array_keys($values)));

        if ($isPostgres) {
            return self::integer($this->database->select($sql . ' RETURNING id', array_values($values))[0]['id'] ?? 0);
        }

        $this->database->run($sql, array_values($values));

        return $this->database->lastId();
    }

    /**
     * @param array<string, mixed> $values
     */
    public function update(int $id, array $values): void
    {
        $assigned = array_map(
            fn(string $column): string => $this->database->identifier($column) . ' = ?',
            array_keys($values),
        );
        $sql = sprintf('UPDATE %s SET %s WHERE id = %d', $this->name(), implode(', ', $assigned), $id);

        if ($values !== []) {
            $this->database->run($sql, array_values($values));
        }
    }

    public function delete(int $id): void
    {
        $this->database->run(sprintf('DELETE FROM %s WHERE id = %d', $this->name(), $id));
    }

    /**
     * The columns and values of an `INSERT`. A row of only default values has no column: MySQL writes it
     * `() VALUES ()`, the others `DEFAULT VALUES`.
     *
     * @param list<string> $columns
     */
    private function inserted(array $columns): string
    {
        $names = implode(', ', array_map($this->database->identifier(...), $columns));
        $marks = implode(', ', array_fill(0, count($columns), '?'));

        return $columns === [] && $this->database->driver() !== 'mysql'
            ? 'DEFAULT VALUES'
            : sprintf('(%s) VALUES (%s)', $names, $marks);
    }

    /**
     * The condition of equal values. An integer is written in the statement: one beyond the range of its column then
     * matches no row, where PostgreSQL refuses it bound.
     *
     * @param array<string, mixed> $values
     *
     * @return array{string, list<mixed>}
     */
    private function where(array $values): array
    {
        $test = fn(string $column, mixed $value): string => $this->database->identifier($column) . match (true) {
            is_int($value) => ' = ' . $value,
            $value === null => ' IS NULL',
            default => ' = ?',
        };
        $conditions = array_map($test, array_keys($values), $values);
        $bound = array_filter($values, static fn(mixed $value): bool => !is_int($value) && $value !== null);

        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), array_values($bound)];
    }

    private function name(): string
    {
        return $this->database->identifier($this->table);
    }

    private static function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
