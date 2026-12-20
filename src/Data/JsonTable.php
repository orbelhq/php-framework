<?php

declare(strict_types=1);

namespace Orbel\Data;

use JsonException;
use Orbel\Http\Page;
use Orbel\Http\Paginated;

/**
 * A table stored in a JSON file, keyed by an integer id: enough to prototype without a database.
 *
 * Every row comes back with its `id`. {@see Repository} turns rows into models. A deleted row stays in the file as
 * `null`, so that its id is never given to a new row, as with an auto-increment key in SQL.
 */
final readonly class JsonTable implements Table
{
    public function __construct(private string $file) {}

    /**
     * @return array<string, mixed>|null
     *
     * @throws JsonException when the file is corrupted
     */
    public function find(int $id): ?array
    {
        $row = $this->read()[$id] ?? null;

        return $row === null ? null : ['id' => $id, ...$row];
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws JsonException when the file is corrupted
     */
    public function findMany(array $ids): array
    {
        $rows = [];

        foreach (array_intersect_key($this->read(), array_flip($ids)) as $id => $row) {
            if ($row !== null) {
                $rows[$id] = ['id' => $id, ...$row];
            }
        }

        return $rows;
    }

    /**
     * Returns one page of rows with the total number of matching rows; see Table::paginate() for the query.
     *
     * @param array<string, mixed> $query
     *
     * @return Paginated<array<string, mixed>>
     *
     * @throws JsonException when the file is corrupted
     */
    public function paginate(Page $page, array $query = []): Paginated
    {
        $sort = is_string($query['sort'] ?? null) ? $query['sort'] : 'id';
        unset($query['sort']);
        $rows = [];

        foreach ($this->read() as $id => $row) {
            if ($row === null) {
                continue;
            }

            $row = ['id' => $id, ...$row];

            if (self::matches($row, $query)) {
                $rows[] = $row;
            }
        }

        $column = ltrim($sort, '-');
        usort($rows, static fn(array $a, array $b): int => ($a[$column] ?? null) <=> ($b[$column] ?? null));
        $rows = str_starts_with($sort, '-') ? array_reverse($rows) : $rows;

        return new Paginated(array_slice($rows, $page->offset(), $page->size), count($rows), $page);
    }

    /**
     * Stores a new row and returns it with its id.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     *
     * @throws JsonException when the file is corrupted
     */
    public function insert(array $values): array
    {
        $rows = $this->read();
        $id = $rows === [] ? 1 : max(array_keys($rows)) + 1;
        unset($values['id']);
        $rows[$id] = $values;
        $this->write($rows);

        return ['id' => $id, ...$values];
    }

    /**
     * Changes the given fields of a row and returns the row, or null when it does not exist.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>|null
     *
     * @throws JsonException when the file is corrupted
     */
    public function update(int $id, array $values): ?array
    {
        $rows = $this->read();

        if (!isset($rows[$id])) {
            return null;
        }

        unset($values['id']);
        $rows[$id] = [...$rows[$id], ...$values];
        $this->write($rows);

        return ['id' => $id, ...$rows[$id]];
    }

    /**
     * @throws JsonException when the file is corrupted
     */
    public function delete(int $id): bool
    {
        $rows = $this->read();

        if (!isset($rows[$id])) {
            return false;
        }

        $rows[$id] = null;
        $this->write($rows);

        return true;
    }

    /**
     * The rows of the file, by id; a deleted row is null.
     *
     * @return array<int, array<string, mixed>|null>
     *
     * @throws JsonException when the file is corrupted
     */
    private function read(): array
    {
        if (!is_file($this->file)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($this->file), true, 512, JSON_THROW_ON_ERROR);
        $rows = [];

        foreach (is_array($decoded) ? $decoded : [] as $id => $row) {
            if (is_array($row) || $row === null) {
                $rows[(int) $id] = $row === null ? null : self::fields($row);
            }
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $query
     */
    private static function matches(array $row, array $query): bool
    {
        foreach ($query as $column => $value) {
            if (($row[$column] ?? null) !== $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function fields(array $row): array
    {
        $fields = [];

        foreach ($row as $key => $value) {
            $fields[(string) $key] = $value;
        }

        return $fields;
    }

    /**
     * @param array<int, array<string, mixed>|null> $rows
     *
     * @throws JsonException
     */
    private function write(array $rows): void
    {
        $directory = dirname($this->file);

        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }

        file_put_contents($this->file, json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), LOCK_EX);
    }
}
