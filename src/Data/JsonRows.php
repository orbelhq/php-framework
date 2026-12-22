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
     * @param array<int, array<array-key, mixed>|null> $rows
     */
    public static function encode(array $rows): string
    {
        return json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private static function value(array $row, string $column): mixed
    {
        return $row[$column] ?? null;
    }
}
