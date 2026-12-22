<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use JsonException;
use Orbel\Domain\Page;
use Orbel\Domain\Pages;
use Orbel\Domain\Paginated;
use Orbel\Domain\RefusedException;
use Orbel\Filesystem\Files;
use Orbel\Filesystem\Folders;
use Orbel\Http\HttpException;
use Orbel\Http\Json;
use Override;

/**
 * A table stored in a JSON file, keyed by an integer id: enough to start without a database; production stores
 * rows in SQL.
 *
 * Every row comes back with its `id`. {@see Repository} turns rows into models. When the row of
 * the highest id is deleted, it stays in the file as `null`, so that its id is never given to a new row, as with an
 * auto-increment key in SQL.
 */
final readonly class JsonTable implements Table
{
    /** The most bytes of the file, 8 MiB: every request reads it whole. */
    private const int MAX_BYTES = 8 * 1024 * 1024;

    /**
     * @param (Closure(string): list<string>)|null $unique the unique columns of a table, from its name
     */
    public function __construct(private string $file, private ?Closure $unique = null) {}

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
        $rows = $this->matching($query);

        return new Paginated(array_slice($rows, $page->offset(), $page->size), new Pages($page, count($rows)));
    }

    /**
     * Returns the first rows in the order of paginate(), with no total.
     *
     * @param positive-int $limit
     * @param array<string, mixed> $query
     *
     * @return list<array<array-key, mixed>>
     *
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function firstRows(int $limit, array $query = []): array
    {
        return array_slice($this->matching($query), 0, $limit);
    }

    /**
     * The rows that match the filters of the query, in its order.
     *
     * @param array<string, mixed> $query
     *
     * @return list<array<array-key, mixed>>
     *
     * @throws JsonException when the file is corrupted
     */
    private function matching(array $query): array
    {
        $list = new ListQuery($query);
        $matches = static fn(array $row): bool => JsonRows::matches($row, $list->filters);
        $rows = array_filter($this->read(), $matches);
        usort($rows, JsonRows::order($list));

        return $rows;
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

        return ['id' => $this->changing(fn(array $rows): int => $this->appended($rows, [$values])), ...$values];
    }

    /**
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function insertMany(array $rows): void
    {
        $this->changing(fn(array $stored): int => $this->appended($stored, $rows));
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
        return $this->changing(fn(array $rows): ?array => $this->updated($rows, $id, $values));
    }

    /**
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function delete(int $id): bool
    {
        return $this->changing(fn(array $rows): bool => $this->deleted($rows, $id));
    }

    /**
     * Runs the change on the rows under the lock of the table, shared by every worker of the machine: two requests
     * never read the same rows and write over each other.
     *
     * @template R
     *
     * @param Closure(array<int, array<array-key, mixed>|null>): R $change
     *
     * @return R
     *
     * @throws JsonException when the file is corrupted
     */
    private function changing(Closure $change): mixed
    {
        Folders::create(dirname($this->file), Folders::PRIVATE_FOLDER);
        $lock = Files::open($this->file . '.lock', Files::PRIVATE_FILE);

        try {
            $lock->lock(LOCK_EX);

            return $change(JsonRows::rows(Files::read($this->file) ?? ''));
        } finally {
            $lock->close();
        }
    }

    /**
     * Stores the rows of an insert or an update.
     *
     * @param array<int, array<array-key, mixed>|null> $rows every row, once written
     * @param array<int, array<array-key, mixed>> $written the values written, by the id of their row
     *
     * @throws RefusedException when another row holds a unique value of a written one
     * @throws HttpException 507 when the file is full
     */
    private function write(array $rows, array $written): void
    {
        $table = basename($this->file, '.json');

        if ($this->unique !== null && JsonRows::repeat($rows, $written, ($this->unique)($table))) {
            throw new RefusedException(SqlTable::CONFLICT);
        }

        $this->store(self::bounded(JsonRows::encode($rows), $table));
    }

    /**
     * The contents, unless the file is full: the cause of the 507, which only the log shows, says what to do.
     */
    private static function bounded(string $contents, string $table): string
    {
        $cause = 'The JSON file of "%s" would exceed 8 MiB: move its rows to a database with STORAGE_DRIVER=database.';

        return strlen($contents) <= self::MAX_BYTES
            ? $contents
            : throw new HttpException(507, 'The storage is full.')->causedBy(
                new ModelException(sprintf($cause, $table)),
            );
    }

    /**
     * Replaces the file in one step: a full disk leaves the old file whole, and a reader sees the old rows or the new
     * ones, never half of them.
     */
    private function store(string $contents): void
    {
        Files::replace($this->file, $contents, Files::PRIVATE_FILE);
    }

    /**
     * @param array<int, array<array-key, mixed>|null> $rows
     * @param array<string, mixed> $values
     *
     * @return array<array-key, mixed>|null
     */
    private function updated(array $rows, int $id, array $values): ?array
    {
        if (!isset($rows[$id])) {
            return null;
        }

        unset($values['id']);
        $rows[$id] = [...$rows[$id], ...$values];
        $this->write($rows, [$id => $values]);

        return ['id' => $id, ...$rows[$id]];
    }

    /**
     * @param array<int, array<array-key, mixed>|null> $rows
     */
    private function deleted(array $rows, int $id): bool
    {
        if (!isset($rows[$id])) {
            return false;
        }

        $rows[$id] = null;
        $this->store(JsonRows::encode($rows));

        return true;
    }

    /**
     * @param array<int, array<array-key, mixed>|null> $rows
     * @param list<array<string, mixed>> $added
     */
    private function appended(array $rows, array $added): int
    {
        $id = $rows === [] ? 0 : max(array_keys($rows));
        $written = [];

        foreach ($added as $values) {
            unset($values['id']);
            $written[++$id] = $values;
        }

        $this->write($rows + $written, $written);

        return $id;
    }

    /**
     * The stored rows of the file, by id, each with its `id`; a deleted row is left out. No lock is needed: the file
     * is only ever replaced whole.
     *
     * @return array<int, array<array-key, mixed>>
     *
     * @throws JsonException when the file is corrupted
     */
    private function read(): array
    {
        return JsonRows::withIds(JsonRows::rows(Files::read($this->file) ?? ''));
    }
}
