<?php

declare(strict_types=1);

namespace Orbel\Data;

use Orbel\Database\Database;
use Orbel\Database\Dialect;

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
        $lock = $hold?->sql($this->database->dialect()) ?? '';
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
     * @param non-empty-list<int|string> $ids
     *
     * @return list<array<string, mixed>>
     */
    public function withIds(array $ids): array
    {
        $tests = implode(', ', array_map(self::operand(...), $ids));
        $sql = sprintf('SELECT * FROM %s WHERE id IN (%s)', $this->name(), $tests);

        return $this->database->select($sql, self::bound($ids));
    }

    /**
     * Whether a row has the value, another one than `$id`.
     */
    public function hasTaken(string $column, mixed $value, int|string|null $id): bool
    {
        $other = $id === null ? '' : ' AND id <> ' . self::operand($id);
        $test = $this->database->identifier($column) . ' = ?' . $other;
        $sql = sprintf('SELECT 1 FROM %s WHERE %s', $this->name(), $test);

        return $value !== null && $this->database->select($sql, [$value, ...self::bound([$id])]) !== [];
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return int|string the id of the new row: the one given, or the one that the table gave it
     */
    public function insert(array $values): int|string
    {
        $isPostgres = $this->database->dialect() === Dialect::Postgres;
        $sql = sprintf('INSERT INTO %s %s', $this->name(), $this->inserted(array_keys($values)));

        if ($isPostgres) {
            return self::id($this->database->select($sql . ' RETURNING id', array_values($values))[0]['id'] ?? 0);
        }

        $this->database->run($sql, array_values($values));

        return self::id($values['id'] ?? $this->database->lastId());
    }

    /**
     * @param array<string, mixed> $values
     */
    public function update(int|string $id, array $values): void
    {
        $assigned = array_map(
            fn(string $column): string => $this->database->identifier($column) . ' = ?',
            array_keys($values),
        );
        [$condition, $bound] = $this->where(['id' => $id]);
        $sql = sprintf('UPDATE %s SET %s%s', $this->name(), implode(', ', $assigned), $condition);

        if ($values !== []) {
            $this->database->run($sql, [...array_values($values), ...$bound]);
        }
    }

    public function delete(int|string $id): void
    {
        [$condition, $bound] = $this->where(['id' => $id]);
        $this->database->run(sprintf('DELETE FROM %s%s', $this->name(), $condition), $bound);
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

        return $columns === [] && $this->database->dialect() !== Dialect::Mysql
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
        $test = fn(string $column, mixed $value): string => $this->database->identifier($column)
            . ($value === null ? ' IS NULL' : ' = ' . self::operand($value));
        $conditions = array_map($test, array_keys($values), $values);

        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), self::bound($values)];
    }

    /**
     * An integer as it is, or the mark of a value that is bound.
     */
    private static function operand(mixed $value): string
    {
        return is_int($value) ? (string) $value : '?';
    }

    /**
     * The values that a mark stands for.
     *
     * @param array<array-key, mixed> $values
     *
     * @return list<mixed>
     */
    private static function bound(array $values): array
    {
        return array_values(array_filter(
            $values,
            static fn(mixed $value): bool => !is_int($value) && $value !== null,
        ));
    }

    private function name(): string
    {
        return $this->database->identifier($this->table);
    }

    /**
     * An id as PHP reads it: an integer, even when the driver gives its digits, or a text.
     */
    private static function id(mixed $value): int|string
    {
        return is_string($value) ? $value : self::integer($value);
    }

    private static function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
