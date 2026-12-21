<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use JsonException;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Filesystem\OpenFile;
use Orbel\Http\Json;
use Orbel\Http\Page;
use Orbel\Http\Pages;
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
        $list = new ListQuery($query);
        $matches = static fn(array $row): bool => JsonRows::matches($row, $list->filters);
        $rows = array_filter($this->read(), $matches);
        usort($rows, JsonRows::order($list));

        return new Paginated(array_slice($rows, $page->offset(), $page->size), new Pages($page, count($rows)));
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
        return $this->changing(static fn(OpenFile $file): ?array => self::updated($file, $id, $values));
    }

    /**
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function delete(int $id): bool
    {
        return $this->changing(static fn(OpenFile $file): bool => self::deleted($file, $id));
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
        return $this->changing(static fn(OpenFile $file): int => self::appended($file, $added));
    }

    /**
     * Runs the change on the file, open under its lock, and closes it.
     *
     * @template R
     *
     * @param Closure(OpenFile): R $change
     *
     * @return R
     *
     * @throws JsonException when the file is corrupted
     */
    private function changing(Closure $change): mixed
    {
        $file = $this->open();

        try {
            return $change($file);
        } finally {
            $file->close();
        }
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<array-key, mixed>|null
     *
     * @throws JsonException when the file is corrupted
     */
    private static function updated(OpenFile $file, int $id, array $values): ?array
    {
        $rows = JsonRows::rows($file);

        if (!isset($rows[$id])) {
            return null;
        }

        unset($values['id']);
        $rows[$id] = [...$rows[$id], ...$values];
        $file->rewrite(JsonRows::encode($rows));

        return ['id' => $id, ...$rows[$id]];
    }

    /**
     * @throws JsonException when the file is corrupted
     */
    private static function deleted(OpenFile $file, int $id): bool
    {
        $rows = JsonRows::rows($file);

        if (!isset($rows[$id])) {
            return false;
        }

        $rows[$id] = null;
        $file->rewrite(JsonRows::encode($rows));

        return true;
    }

    /**
     * @param list<array<string, mixed>> $added
     *
     * @throws JsonException when the file is corrupted
     */
    private static function appended(OpenFile $file, array $added): int
    {
        $rows = JsonRows::rows($file);
        $id = $rows === [] ? 0 : max(array_keys($rows));

        foreach ($added as $values) {
            unset($values['id']);
            $rows[++$id] = $values;
        }

        $file->rewrite(JsonRows::encode($rows));

        return $id;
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

        return $file === null ? [] : self::stored($file);
    }

    /**
     * @return array<int, array<array-key, mixed>>
     *
     * @throws JsonException when the file is corrupted
     */
    private static function stored(OpenFile $file): array
    {
        try {
            $file->lock(LOCK_SH);

            return JsonRows::withIds(JsonRows::rows($file));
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

}
