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
use Orbel\Http\Pages;
use Orbel\Http\Paginated;
use Override;
use PDOException;

/**
 * A table of the SQL database, with an integer `id` primary key. Its migration creates it.
 */
final readonly class SqlTable implements Table
{
    public const string CONFLICT = 'The data conflicts with a stored row, such as a value that must be unique.';

    public const string UNFIT_VALUE = 'A value does not fit its column, such as a number or a text too large for it.';

    /** SQLSTATE of a value out of the range of its column, such as 9999999999 for an INTEGER of PostgreSQL. */
    private const string NUMERIC_OUT_OF_RANGE = '22003';

    /**
     * The SQLSTATE of a value that its column cannot hold: a text too long, a number out of range, a date or a time
     * that is none, then, on PostgreSQL only, a character the encoding refuses or a text that is not of the type of
     * its column. MySQL reports these last two outside class 22, and SQLite never refuses a value: they stay a 500
     * there. The other codes of class 22, such as a division by zero, are errors of the database and stay a 500.
     */
    private const array UNFIT = ['22001', self::NUMERIC_OUT_OF_RANGE, '22007', '22008', '22021', '22P02', '22P05'];

    private const int INT4_MIN = -2_147_483_648;

    private const int INT4_MAX = 2_147_483_647;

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
        return self::reading(fn(): ?array => $this->db->find($this->name, $id), static fn(): null => null);
    }

    #[Override]
    public function findMany(array $ids): array
    {
        $fitting = fn(): array => $this->rowsOf(array_values(array_filter($ids, self::fitsInt4(...))));

        return self::reading(fn(): array => $this->rowsOf($ids), $fitting);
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

        return self::reading(fn(): Paginated => $this->db->paginate($sql, $params, $page), $none);
    }

    #[Override]
    public function firstRows(int $limit, array $query = []): array
    {
        [$sql, $params] = $this->listing($query);

        $rows = fn(): array => $this->db->select(sprintf('%s LIMIT %d', $sql, $limit), $params);

        return self::reading($rows, static fn(): array => []);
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

        return $values === [] || $this->changes($id, $values) ? $this->find($id) : null;
    }

    /**
     * Writes the values of the row, or answers false when its id is beyond the range of an INTEGER id column, which
     * holds no such row.
     *
     * @param non-empty-array<string, mixed> $values
     */
    private function changes(int $id, array $values): bool
    {
        try {
            $this->db->update($this->name, $id, self::columns($values));

            return true;
        } catch (PDOException $error) {
            return $this->isMissing($id, $error) ? false : throw self::refused($error);
        }
    }

    private function isMissing(int $id, PDOException $error): bool
    {
        return self::isOutOfRange($error) && !self::fitsInt4($id);
    }

    /**
     * Deletes the row; an id beyond the range of the id column holds no row.
     */
    #[Override]
    public function delete(int $id): bool
    {
        $delete = fn(): bool => $this->db->delete($this->name, $id);

        return self::guard(static fn(): bool => self::reading($delete, static fn(): bool => false));
    }

    /**
     * A write refused by a constraint of the table (UNIQUE, foreign key, NOT NULL: SQLSTATE class 23) is a 409, such as
     * two requests that create the same email at the same time, after both passed the `unique` rule. A delete that a
     * foreign key refuses is one too. A value that its column cannot hold, such as 9999999999 for an INTEGER of
     * PostgreSQL or a text too long for its VARCHAR, is a 422.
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
            throw self::refused($error);
        }
    }

    /**
     * The answer to a write the database refused, which keeps the error as its cause, or the error itself.
     */
    private static function refused(PDOException $error): HttpException|PDOException
    {
        return self::refusal($error)?->causedBy($error) ?? $error;
    }

    /**
     * A 409 for a constraint of the table (SQLSTATE class 23), a 422 for a value that its column cannot hold, such
     * as a number or a text too large for it, else null.
     */
    private static function refusal(PDOException $error): ?HttpException
    {
        $code = (string) $error->getCode();

        return match (true) {
            str_starts_with($code, '23') => new HttpException(409, self::CONFLICT),
            in_array($code, self::UNFIT, true) => new HttpException(422, self::UNFIT_VALUE),
            default => null,
        };
    }

    /**
     * A read with a value out of the range of its column, such as an id over 2,147,483,647 in an INTEGER column of
     * PostgreSQL, matches no row: it gives the result of no row instead of an error. Inside a transaction,
     * PostgreSQL still aborts the transaction: its next statement fails.
     *
     * @template R
     *
     * @param Closure(): R $read
     * @param Closure(): R $none
     *
     * @return R
     */
    private static function reading(Closure $read, Closure $none): mixed
    {
        try {
            return $read();
        } catch (PDOException $error) {
            return self::isOutOfRange($error) ? $none() : throw $error;
        }
    }

    /**
     * Whether the id fits an INTEGER column, the only id column a 64-bit id overflows.
     */
    private static function fitsInt4(int $id): bool
    {
        return $id >= self::INT4_MIN && $id <= self::INT4_MAX;
    }

    private static function isOutOfRange(PDOException $error): bool
    {
        return $error->getCode() === self::NUMERIC_OUT_OF_RANGE;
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
