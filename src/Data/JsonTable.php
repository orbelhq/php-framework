<?php

declare(strict_types=1);

namespace Orbel\Data;

use JsonException;
use Orbel\Http\Page;
use Orbel\Http\Paginated;

/**
 * A table stored in a JSON file, keyed by an integer id: enough to prototype without a database.
 *
 * Every row comes back with its `id`. {@see Repository} turns rows into models.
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
     * Returns one page of rows, ordered by id, with the total number of rows.
     *
     * @return Paginated<array<string, mixed>>
     *
     * @throws JsonException when the file is corrupted
     */
    public function paginate(Page $page): Paginated
    {
        $rows = $this->read();
        ksort($rows);
        $slice = array_slice($rows, $page->offset(), $page->size, true);
        $items = array_map(static fn(int $id): array => ['id' => $id, ...$slice[$id]], array_keys($slice));

        return new Paginated($items, count($rows), $page);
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

        unset($rows[$id]);
        $this->write($rows);

        return true;
    }

    /**
     * @return array<int, array<string, mixed>>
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
            if (is_array($row)) {
                $rows[(int) $id] = self::fields($row);
            }
        }

        return $rows;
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
     * @param array<int, array<string, mixed>> $rows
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
