<?php

declare(strict_types=1);

namespace Orbel\Data;

use JsonException;
use Orbel\Http\Page;
use Orbel\Http\Paginated;
use Override;
use RuntimeException;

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
     * @return array<string, mixed>|null
     *
     * @throws JsonException when the file is corrupted
     */
    #[Override]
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
    #[Override]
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
    #[Override]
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
     * @return array<string, mixed>
     *
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function insert(array $values): array
    {
        $file = $this->open();

        try {
            $rows = self::rows($file);
            $id = $rows === [] ? 1 : max(array_keys($rows)) + 1;
            unset($values['id']);
            $rows[$id] = $values;
            self::write($file, $rows);

            return ['id' => $id, ...$values];
        } finally {
            fclose($file);
        }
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
            self::write($file, $rows);

            return ['id' => $id, ...$rows[$id]];
        } finally {
            fclose($file);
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
            self::write($file, $rows);

            return true;
        } finally {
            fclose($file);
        }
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
        $file = is_file($this->file) ? fopen($this->file, 'r') : false;

        if ($file === false) {
            return [];
        }

        try {
            flock($file, LOCK_SH);

            return self::rows($file);
        } finally {
            fclose($file);
        }
    }

    /**
     * Opens the file to change it, under a lock shared by every worker of the machine: two requests never read the
     * same rows and write over each other, and a reader never sees half a file. Closing the file releases the lock.
     *
     * @return resource
     */
    private function open()
    {
        $directory = dirname($this->file);

        if (!is_dir($directory) && !@mkdir($directory, 0o700, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('The folder "%s" cannot be created.', $directory));
        }

        $file = @fopen($this->file, 'c+');

        if ($file === false || !flock($file, LOCK_EX)) {
            throw new RuntimeException(sprintf('The table "%s" cannot be opened.', $this->file));
        }

        // The rows are readable by their owner only, whatever the umask; a file of another owner keeps its mode.
        @chmod($this->file, 0o600);

        return $file;
    }

    /**
     * @param resource $file
     *
     * @return array<int, array<string, mixed>|null>
     *
     * @throws JsonException when the file is corrupted
     */
    private static function rows($file): array
    {
        $contents = (string) stream_get_contents($file, null, 0);
        $decoded = $contents === '' ? [] : json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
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
     * @param resource $file
     * @param array<int, array<string, mixed>|null> $rows
     *
     * @throws JsonException
     */
    private static function write($file, array $rows): void
    {
        $json = json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);

        if (!ftruncate($file, 0) || !rewind($file) || fwrite($file, $json) === false) {
            throw new RuntimeException('The table cannot be written.');
        }
    }
}
