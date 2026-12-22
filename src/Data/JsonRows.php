<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use JsonException;
use Orbel\Http\Json;

/**
 * The rows of a {@see JsonTable} file: read, written, filtered and sorted.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class JsonRows
{
    /**
     * The rows of the contents of a file, by id, a deleted row being null.
     *
     * @return array<int, array<array-key, mixed>|null>
     *
     * @throws JsonException when the file is corrupted
     */
    public static function rows(string $contents): array
    {
        $rows = [];

        foreach (array_filter(self::decoded($contents), self::isRow(...)) as $id => $row) {
            $rows[(int) $id] = is_array($row) ? $row : null;
        }

        return $rows;
    }

    /**
     * A stored row, or `null` for a deleted one; any other entry of the file is no row.
     */
    private static function isRow(mixed $entry): bool
    {
        return is_array($entry) || $entry === null;
    }

    /**
     * The JSON of the file, an empty one being no row; anything but an object or an array holds no row either.
     *
     * @return array<mixed>
     *
     * @throws JsonException when the file is corrupted
     */
    private static function decoded(string $contents): array
    {
        $decoded = $contents === '' ? [] : Json::parse($contents);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * The rows that are not deleted, each with its `id`.
     *
     * @param array<int, array<array-key, mixed>|null> $rows
     *
     * @return array<int, array<array-key, mixed>>
     */
    public static function withIds(array $rows): array
    {
        $stored = [];

        foreach (array_filter($rows, static fn(?array $row): bool => $row !== null) as $id => $row) {
            $stored[$id] = ['id' => $id, ...$row];
        }

        return $stored;
    }

    /**
     * @param array<array-key, mixed> $row
     * @param array<string, mixed> $filters
     */
    public static function matches(array $row, array $filters): bool
    {
        return array_all($filters, static fn(mixed $value, string $column): bool => ($row[$column] ?? null) === $value);
    }

    /**
     * Sorts on the column, in its direction, then on the id, ascending.
     *
     * @return Closure(array<array-key, mixed>, array<array-key, mixed>): int
     */
    public static function order(ListQuery $list): Closure
    {
        return static fn(array $a, array $b): int => self::compared($a, $b, $list);
    }

    /**
     * @param array<array-key, mixed> $a
     * @param array<array-key, mixed> $b
     */
    private static function compared(array $a, array $b, ListQuery $list): int
    {
        [$first, $second] = $list->descending ? [$b, $a] : [$a, $b];
        $order = self::value($first, $list->column) <=> self::value($second, $list->column);

        return $order !== 0 ? $order : $a['id'] <=> $b['id'];
    }

    /**
     * The contents of the file. Of the deleted rows, it keeps only one of the highest id, which the next row follows.
     *
     * @param array<int, array<array-key, mixed>|null> $rows
     */
    public static function encode(array $rows): string
    {
        $last = max([0, ...array_keys($rows)]);
        $isKept = static fn(?array $row, int $id): bool => $row !== null || $id === $last;
        $kept = array_filter($rows, $isKept, ARRAY_FILTER_USE_BOTH);

        return json_encode($kept, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    }

    /**
     * Whether one of the written rows holds, in a unique column that it writes, a value that another row holds too.
     * A null or absent value is held by none.
     *
     * @param array<int, array<array-key, mixed>|null> $rows every row, once written
     * @param array<int, array<array-key, mixed>> $written the values written, by the id of their row
     * @param list<string> $unique
     */
    public static function repeat(array $rows, array $written, array $unique): bool
    {
        return array_any($unique, static fn(string $column): bool => self::repeatIn($rows, $written, $column));
    }

    /**
     * @param array<int, array<array-key, mixed>|null> $rows
     * @param array<int, array<array-key, mixed>> $written
     */
    private static function repeatIn(array $rows, array $written, string $column): bool
    {
        $counts = array_count_values(self::held($rows, $column));

        return array_any(self::held($written, $column), static fn(string $value): bool => $counts[$value] > 1);
    }

    /**
     * The values that the rows hold in the column, as JSON: `1` is not `"1"`.
     *
     * @param array<int, array<array-key, mixed>|null> $rows
     *
     * @return list<string>
     */
    private static function held(array $rows, string $column): array
    {
        $values = array_column(self::withIds($rows), $column);
        $present = array_filter($values, static fn(mixed $value): bool => $value !== null);

        return array_values(array_map(Json::encode(...), $present));
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private static function value(array $row, string $column): mixed
    {
        return $row[$column] ?? null;
    }
}
