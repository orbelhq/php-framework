<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use Orbel\Database\Database;
use Orbel\Database\DatabaseException;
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
        if ($ids === []) {
            return [];
        }

        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $rows = $this->db->select(sprintf('SELECT * FROM %s WHERE id IN (%s)', $this->name, $marks), $ids);

        $keyed = [];

        foreach ($rows as $row) {
            $keyed[is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0] = $row;
        }

        return $keyed;
    }

    #[Override]
    public function paginate(Page $page, array $query = []): Paginated
    {
        $sort = is_string($query['sort'] ?? null) ? $query['sort'] : 'id';
        unset($query['sort']);
        $where = array_map(static fn(string $name): string => Database::identifier($name) . ' = ?', array_keys($query));
        $column = Database::identifier(ltrim($sort, '-'));
        $sql = sprintf(
            'SELECT * FROM %s%s ORDER BY %s%s%s',
            $this->name,
            $where === [] ? '' : ' WHERE ' . implode(' AND ', $where),
            $column,
            str_starts_with($sort, '-') ? ' DESC' : '',
            $column === 'id' ? '' : ', id',
        );

        return $this->db->paginate($sql, array_values($query), $page);
    }

    #[Override]
    public function insert(array $values): array
    {
        unset($values['id']);

        $id = self::guard(fn(): int => $this->db->insert($this->name, self::columns($values)));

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
        self::guard(fn() => $this->db->transaction(function () use ($rows): void {
            foreach ($rows as $values) {
                unset($values['id']);
                $this->db->insert($this->name, self::columns($values));
            }
        }));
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
            if (!str_starts_with((string) $error->getCode(), '23')) {
                throw $error;
            }

            throw new HttpException(409, self::CONFLICT, previous: $error);
        }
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
