<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
use Orbel\Database\Sql;
use Orbel\Http\HttpException;
use Orbel\Http\Json;
use Orbel\Http\Page;
use Orbel\Http\Paginated;
use Override;
use PDOException;

/**
 * A table of the SQL database, with an integer `id` primary key. Its migration creates it.
 */
final readonly class SqlTable implements Table
{
    public const string CONFLICT = 'The data conflicts with a stored row, such as a value that must be unique.';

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
        return $this->db->find($this->name, $id);
    }

    #[Override]
    public function findMany(array $ids): array
    {
        return $ids === [] ? [] : $this->rowsOf($ids);
    }

    /**
     * @param non-empty-list<int> $ids
     *
     * @return array<int, array<array-key, mixed>>
     */
    private function rowsOf(array $ids): array
    {
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $rows = $this->db->select(sprintf('SELECT * FROM %s WHERE id IN (%s)', $this->name, $marks), $ids);

        return array_combine(array_map(Database::idOf(...), $rows), $rows);
    }

    #[Override]
    public function paginate(Page $page, array $query = []): Paginated
    {
        [$sql, $params] = $this->listing($query);

        return $this->db->paginate($sql, $params, $page);
    }

    #[Override]
    public function firstRows(int $limit, array $query = []): array
    {
        [$sql, $params] = $this->listing($query);

        return $this->db->select(sprintf('%s LIMIT %d', $sql, $limit), $params);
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
        $id = self::guard(fn(): int => $this->insertRow($values));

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
        self::guard(fn(): array => $this->db->transaction($insert));
    }

    /**
     * Inserts the row without its `id`, which the table gives, and returns that id.
     *
     * @param array<string, mixed> $values
     */
    private function insertRow(array $values): int
    {
        unset($values['id']);

        return $this->db->insert($this->name, self::columns($values));
    }

    #[Override]
    public function update(int $id, array $values): ?array
    {
        unset($values['id']);

        if ($values !== []) {
            self::guard(fn(): int => $this->db->update($this->name, $id, self::columns($values)));
        }

        return $this->find($id);
    }

    #[Override]
    public function delete(int $id): bool
    {
        return self::guard(fn(): bool => $this->db->delete($this->name, $id));
    }

    /**
     * A write refused by a constraint of the table (UNIQUE, foreign key, NOT NULL: SQLSTATE class 23) is a 409, such as
     * two requests that create the same email at the same time, after both passed the `unique` rule.
     *
     * A delete that a foreign key refuses is one too.
     *
     * @template R
     *
     * @param Closure(): R $write
     *
     * @return R
     */
    private static function guard(Closure $write): mixed
    {
        try {
            return $write();
        } catch (PDOException $error) {
            throw self::conflict($error);
        }
    }

    /**
     * A 409 for a write refused by a constraint, else the error itself.
     */
    private static function conflict(PDOException $error): HttpException|PDOException
    {
        return str_starts_with((string) $error->getCode(), '23')
            ? new HttpException(409, self::CONFLICT)->causedBy($error)
            : $error;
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
     * A column holds text: an array is stored as JSON, which a model reads back as an array.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function columns(array $values): array
    {
        return array_map(static fn(mixed $value): mixed => is_array($value) ? Json::encode($value) : $value, $values);
    }
}
