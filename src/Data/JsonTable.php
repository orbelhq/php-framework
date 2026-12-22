<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use JsonException;
use Orbel\Http\HttpException;
use Orbel\Http\Page;
use Orbel\Http\Pages;
use Orbel\Http\Paginated;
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
    private RowsFile $file;

    /**
     * @param (Closure(string): list<string>)|null $unique the unique columns of a table, from its name
     */
    public function __construct(string $file, private ?Closure $unique = null)
    {
        $this->file = new RowsFile($file);
    }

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

        return ['id' => $this->file->changing(fn(array $rows): int => $this->appended($rows, [$values])), ...$values];
    }

    /**
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function insertMany(array $rows): void
    {
        $this->file->changing(fn(array $stored): int => $this->appended($stored, $rows));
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
        return $this->file->changing(fn(array $rows): ?array => $this->updated($rows, $id, $values));
    }

    /**
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function change(int $id, Closure $change): ?array
    {
        return $this->file->changing(fn(array $rows): ?array => $this->changed($rows, $id, $change));
    }

    /**
     * @param array<int, array<array-key, mixed>|null> $rows
     * @param Closure(array<array-key, mixed>): array<string, mixed> $change
     *
     * @return array<array-key, mixed>|null
     */
    private function changed(array $rows, int $id, Closure $change): ?array
    {
        if (!isset($rows[$id])) {
            return null;
        }

        $row = ['id' => $id, ...$rows[$id]];
        $values = $change($row);
        unset($values['id']);

        return $values === [] ? $row : $this->updated($rows, $id, $values);
    }

    /**
     * @throws JsonException when the file is corrupted
     */
    #[Override]
    public function delete(int $id): bool
    {
        return $this->file->changing(fn(array $rows): bool => $this->deleted($rows, $id));
    }

    /**
     * Stores the rows of an insert or an update.
     *
     * @param array<int, array<array-key, mixed>|null> $rows every row, once written
     * @param array<int, array<array-key, mixed>> $written the values written, by the id of their row
     *
     * @throws HttpException 409 when another row holds a unique value of a written one, 507 when the file is full
     */
    private function write(array $rows, array $written): void
    {
        if ($this->unique !== null && JsonRows::repeat($rows, $written, ($this->unique)($this->file->table()))) {
            throw new HttpException(409, SqlTable::CONFLICT);
        }

        $this->file->grow($rows);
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
        $this->file->replace($rows);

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
        return JsonRows::withIds($this->file->rows());
    }
}
