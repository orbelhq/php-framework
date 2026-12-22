<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Database\Sql;
use Orbel\Http\Json;
use Orbel\Http\Page;
use Orbel\Http\Pages;
use Orbel\Http\Paginated;
use Override;

/**
 * A table of the SQL database, with an integer `id` primary key. Its migration creates it.
 */
final readonly class SqlTable implements Table
{
    public const string CONFLICT = 'The data conflicts with a stored row, such as a value that must be unique.';

    public const string UNFIT_VALUE = 'A value does not fit its column, such as a number or a text too large for it.';

    private string $name;

    /**
     * @throws DatabaseException when the name is not a plain identifier: it is written into SQL
     */
    public function __construct(private Database $db, string $name)
    {
        $this->name = Database::identifier($name);
    }

    #[Override]
    public function find(int $id): ?array
    {
        return SqlRefusal::reading(fn(): ?array => $this->db->find($this->name, $id), static fn(): null => null);
    }

    #[Override]
    public function findMany(array $ids): array
    {
        $fitting = fn(): array => $this->rowsOf(array_values(array_filter($ids, SqlRefusal::fitsInt4(...))));

        return SqlRefusal::reading(fn(): array => $this->rowsOf($ids), $fitting);
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<array-key, mixed>>
     */
    private function rowsOf(array $ids): array
    {
        return $ids === [] ? [] : $this->rowsIn($ids);
    }

    /**
     * @param non-empty-list<int> $ids
     *
     * @return array<int, array<array-key, mixed>>
     */
    private function rowsIn(array $ids): array
    {
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $rows = $this->db->select(sprintf('SELECT * FROM %s WHERE id IN (%s)', $this->name, $marks), $ids);

        return array_combine(array_map(Database::idOf(...), $rows), $rows);
    }

    #[Override]
    public function paginate(Page $page, array $query = []): Paginated
    {
        [$sql, $params] = $this->listing($query);
        $none = static fn(): Paginated => new Paginated([], new Pages($page, 0));

        return SqlRefusal::reading(fn(): Paginated => $this->db->paginate($sql, $params, $page), $none);
    }

    #[Override]
    public function firstRows(int $limit, array $query = []): array
    {
        [$sql, $params] = $this->listing($query);

        $rows = fn(): array => $this->db->select(sprintf('%s LIMIT %d', $sql, $limit), $params);

        return SqlRefusal::reading($rows, static fn(): array => []);
    }

    /**
     * The SELECT of the matching rows in their order, and its parameters.
     *
     * @param array<string, mixed> $query
     *
     * @return array{string, list<mixed>}
     */
    private function listing(array $query): array
    {
        $list = new ListQuery($query);
        [$condition, $params] = Sql::where($list->filters);

        return [sprintf('SELECT * FROM %s%s ORDER BY %s', $this->name, $condition, self::orderBy($list)), $params];
    }

    #[Override]
    public function insert(array $values): array
    {
        $id = SqlRefusal::guard(fn(): int => $this->insertRow($values));

        return $this->db->find($this->name, $id) ?? throw new DatabaseException(sprintf(
            'The row inserted in "%s" is stored but cannot be read back: the table needs an integer "id" primary key.',
            $this->name,
        ));
    }

    /**
     * Inserts the rows in one transaction (the open one, when there is one), without reading them back.
     */
    #[Override]
    public function insertMany(array $rows): void
    {
        $insert = fn(): array => array_map($this->insertRow(...), $rows);
        SqlRefusal::guard(fn(): array => $this->db->transaction($insert));
    }

    /**
     * Inserts the row without its `id`, which the table gives, and returns that id.
     *
     * @param array<string, mixed> $values
     */
    private function insertRow(array $values): int
    {
        return $this->db->insert($this->name, self::written($values));
    }

    #[Override]
    public function update(int $id, array $values): ?array
    {
        $columns = self::written($values);
        $write = fn(): int => $this->db->update($this->name, $id, $columns);

        return $columns === [] || SqlRefusal::unlessMissing($id, $write) !== null ? $this->find($id) : null;
    }

    /**
     * Reads the row under its lock (see Database::findForUpdate()) and writes the values in the same transaction,
     * the open one when there is one: the lock is then held until that one ends. On MySQL, the read of an unknown id
     * locks the gap where it would be, and an insert there waits for that end too. On PostgreSQL, an id beyond the
     * range of its column leaves the open transaction aborted, as a read does.
     */
    #[Override]
    public function change(int $id, Closure $change): ?array
    {
        $changed = fn(): ?array => $this->changed($id, $change);

        return SqlRefusal::unlessMissing($id, fn(): ?array => $this->db->writing($changed));
    }

    /**
     * @param Closure(array<array-key, mixed>): array<string, mixed> $change
     *
     * @return array<array-key, mixed>|null
     */
    private function changed(int $id, Closure $change): ?array
    {
        $row = $this->db->findForUpdate($this->name, $id);

        return $row === null ? null : $this->rewritten($id, $row, $change($row));
    }

    /**
     * Writes the values, when there are some, and returns the row with them.
     *
     * @param array<array-key, mixed> $row
     * @param array<string, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    private function rewritten(int $id, array $row, array $values): array
    {
        $columns = self::written($values);

        if ($columns !== []) {
            $this->db->update($this->name, $id, $columns);
        }

        return [...$row, ...$columns];
    }

    /**
     * Deletes the row; an id beyond the range of the id column holds no row.
     */
    #[Override]
    public function delete(int $id): bool
    {
        $delete = fn(): bool => $this->db->delete($this->name, $id);

        return SqlRefusal::guard(static fn(): bool => SqlRefusal::reading($delete, static fn(): bool => false));
    }

    /**
     * The sort, then the id: rows with the same value come in the order of their ids.
     */
    private static function orderBy(ListQuery $list): string
    {
        $column = Database::identifier($list->column);

        return $column . ($list->descending ? ' DESC' : '') . ($column === 'id' ? '' : ', id');
    }

    /**
     * The columns that a write sets: every value but the `id`, which the table gives, and an array as JSON text,
     * which a model reads back as an array.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function written(array $values): array
    {
        unset($values['id']);

        return array_map(static fn(mixed $value): mixed => is_array($value) ? Json::encode($value) : $value, $values);
    }
}
