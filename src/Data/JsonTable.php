<?php

declare(strict_types=1);

namespace Orbel\Data;

use JsonException;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Filesystem\OpenFile;
use Orbel\Http\Json;
use Orbel\Http\Page;
use Orbel\Http\Paginated;
use Override;

/**
 * A table stored in a JSON file, keyed by an integer id: enough to start without a database; production stores
 * rows in SQL.
 *
 * Every row comes back with its `id`. {@see Repository} turns rows into models. A deleted row stays in the file as
 * `null`, so that its id is never given to a new row, as with an auto-increment key in SQL.
 */
final readonly class JsonTable implements Table
{
    public function __construct(private string $file) {}

    /**
     * @return array<array-key, mixed>|null
     *
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function find(int $id): ?array
    {
        return $this->read()[$id] ?? null;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<array-key, mixed>>
     *
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function findMany(array $ids): array
    {
        return array_intersect_key($this->read(), array_flip($ids));
    }

    /**
     * Returns one page of rows with the total number of matching rows; see Table::paginate() for the query.
     *
     * @param array<string, mixed> $query
     *
     * @return Paginated<array<array-key, mixed>>
     *
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function paginate(Page $page, array $query = []): Paginated
    {
        $sort = is_string($query['sort'] ?? null) ? $query['sort'] : 'id';
        unset($query['sort']);
        $rows = array_values(array_filter($this->read(), static fn(array $row): bool => self::matches($row, $query)));

        $column = ltrim($sort, '-');
        $direction = str_starts_with($sort, '-') ? -1 : 1;
        usort($rows, static function (array $a, array $b) use ($column, $direction): int {
            $order = $direction * (($a[$column] ?? null) <=> ($b[$column] ?? null));

            return $order !== 0 ? $order : $a['id'] <=> $b['id'];
        });

        return new Paginated(array_slice($rows, $page->offset(), $page->size), count($rows), $page);
    }

    /**
     * Stores a new row and returns it with its id.
     *
     * @param array<string, mixed> $values
     *
     * @return array<array-key, mixed>
     *
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function insert(array $values): array
    {
        unset($values['id']);

        return ['id' => $this->append([$values]), ...$values];
    }

    /**
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function insertMany(array $rows): void
    {
        $this->append($rows);
    }

    /**
     * Changes the given fields of a row and returns the row, or null when it does not exist.
     *
     * @param array<string, mixed> $values
     *
     * @return array<array-key, mixed>|null
     *
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function update(int $id, array $values): ?array
    {
        $file = $this->open();

        try {
            $rows = self::rows($file);

            if (!isset($rows[$id])) {
                return null;
            }

            unset($values['id']);
            $rows[$id] = [...$rows[$id], ...$values];
            $file->rewrite(self::encode($rows));

            return ['id' => $id, ...$rows[$id]];
        } finally {
            $file->close();
        }
    }

    /**
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function delete(int $id): bool
    {
        $file = $this->open();

        try {
            $rows = self::rows($file);

            if (!isset($rows[$id])) {
                return false;
            }

            $rows[$id] = null;
            $file->rewrite(self::encode($rows));

            return true;
        } finally {
            $file->close();
        }
    }

    /**
     * Stores the new rows under one lock and one write of the file, each with the next id.
     *
     * @param list<array<string, mixed>> $added
     *
     * @return int the id of the last row
     *
     * @throws JsonException when the file is corrupted
     */
    private function append(array $added): int
    {
        $file = $this->open();

        try {
            $rows = self::rows($file);
            $id = $rows === [] ? 0 : max(array_keys($rows));

            foreach ($added as $values) {
                unset($values['id']);
                $rows[++$id] = $values;
            }

            $file->rewrite(self::encode($rows));

            return $id;
        } finally {
            $file->close();
        }
    }

    /**
     * The stored rows of the file, by id, each with its `id`; a deleted row is left out.
     *
     * @return array<int, array<array-key, mixed>>
     *
     * @throws JsonException when the file is corrupted
     */
    private function read(): array
    {
        $file = Files::openToRead($this->file);

        if ($file === null) {
            return [];
        }

        try {
            $file->lock(LOCK_SH);
            $stored = [];

            foreach (self::rows($file) as $id => $row) {
                if ($row !== null) {
                    $stored[$id] = ['id' => $id, ...$row];
                }
            }

            return $stored;
        } finally {
            $file->close();
        }
    }

    /**
     * Opens the file to change it, under a lock shared by every worker of the machine: two requests never read the
     * same rows and write over each other, and a reader never sees half a file. Closing the file releases the lock.
     */
    private function open(): OpenFile
    {
        Folders::create(dirname($this->file), Folders::PRIVATE_FOLDER);
        $file = Files::open($this->file, Files::PRIVATE_FILE);
        $file->lock(LOCK_EX);

        return $file;
    }

    /**
     * @return array<int, array<array-key, mixed>|null>
     *
     * @throws JsonException when the file is corrupted
     */
    private static function rows(OpenFile $file): array
    {
        $contents = $file->contents();
        $decoded = $contents === '' ? [] : Json::parse($contents);
        $rows = [];

        foreach (is_array($decoded) ? $decoded : [] as $id => $row) {
            if (is_array($row) || $row === null) {
                $rows[(int) $id] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param array<array-key, mixed> $row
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
     * @param array<int, array<array-key, mixed>|null> $rows
     */
    private static function encode(array $rows): string
    {
        return json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    }
}
