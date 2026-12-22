<?php

declare(strict_types=1);

namespace Orbel\Data;

use Closure;
use Orbel\Http\HttpException;
use Orbel\Http\Input;
use Orbel\Http\Page;
use Orbel\Http\Paginated;
use ReflectionClass;

/**
 * Stores one model in its table (a JSON file, or SQL with `STORAGE_DRIVER=database`). A project repository only
 * names its model:
 *
 * ```php
 * // @extends Repository<User>
 * final class UserRepository extends Repository
 * {
 *     protected string $model = User::class;
 * }
 * ```
 *
 * The table is named after the model: `User` is stored in `users`, `OrderLine` in `order_lines`. `get()`,
 * `update()`, `change()` and `delete()` answer 404 when the id does not exist, so a controller has no check to write.
 *
 * @template T of object
 */
abstract class Repository
{
    /** @var class-string<T> the model class, declared by the project repository */
    abstract protected string $model { get; }

    private Table $table;

    private string $name;

    /** @var Hydrator<T> */
    private Hydrator $hydrator;

    public function __construct(Storage $storage)
    {
        $this->hydrator = new Hydrator($this->model);
        $this->name = new ReflectionClass($this->model)->getShortName();
        $this->table = $storage->table(Plural::table($this->name));
    }

    /**
     * Returns the model, or null when it does not exist.
     *
     * @return T|null
     */
    public function find(int $id): ?object
    {
        $row = $this->table->find($id);

        return $row === null ? null : $this->build($row);
    }

    /**
     * Returns the model.
     *
     * @return T
     *
     * @throws HttpException 404 when it does not exist
     */
    public function get(int $id): object
    {
        return $this->find($id) ?? throw $this->notFound($id);
    }

    /**
     * Returns the first model with these values, or null: `first(['email' => $email])`.
     *
     * @param array<string, mixed> $where
     *
     * @return T|null
     */
    public function first(array $where): ?object
    {
        $row = $this->table->firstRows(1, $where)[0] ?? null;

        return $row === null ? null : $this->build($row);
    }

    /**
     * Returns the models of these ids, keyed by id, in one read: `$users->findMany([1, 2])[1]`.
     *
     * @param list<int> $ids
     *
     * @return array<int, T>
     */
    public function findMany(array $ids): array
    {
        return array_map($this->build(...), $this->table->findMany(array_values(array_unique($ids))));
    }

    /**
     * Returns one page of models. The query, such as the validated input of the list, filters by equal values and
     * sorts by `sort` (`-id` for descending): `paginate($page, ['user_id' => 3])`.
     *
     * @param Input|array<string, mixed> $query
     *
     * @return Paginated<T>
     */
    public function paginate(Page $page, Input|array $query = []): Paginated
    {
        return $this->table->paginate($page, self::values($query))->map($this->build(...));
    }

    /**
     * Stores a new row, such as the validated input, and returns it as a model.
     *
     * @param Input|array<string, mixed> $values
     *
     * @return T
     */
    public function create(Input|array $values): object
    {
        return $this->build($this->table->insert(self::values($values)));
    }

    /**
     * Changes the given fields of a model and returns it.
     *
     * @param Input|array<string, mixed> $values
     *
     * @return T
     *
     * @throws HttpException 404 when it does not exist
     */
    public function update(int $id, Input|array $values): object
    {
        $row = $this->table->update($id, self::values($values)) ?? throw $this->notFound($id);

        return $this->build($row);
    }

    /**
     * Gives the model to the function, stores the model that it returns and returns it, as one step: of two requests
     * that change the same model at the same time, the second waits, then receives what the first stored. A rule of
     * the model therefore holds on its stored state:
     * `change($id, static fn(Order $order): Order => $order->cancelled())`.
     *
     * Only the fields that the function changed are written, and the model returned holds the values given, not
     * read again; a date is compared and returned to the second, in the timezone of PHP. Nothing is written when the
     * function throws, and its error is thrown as it is. The function must be short and must not use the storage: on
     * a JSON file it holds the lock of the table, and a write to that table waits for ever; on SQLite it holds the
     * write lock of the whole database. Inside a `transaction()` already open on SQLite, no lock is taken at the
     * start: of two such changes at once, the second is refused (`database is locked`, a `500`) instead of waiting. A
     * deadlock or a lock that a database server stops waiting for is a `500` too.
     *
     * @param Closure(T): T $change
     *
     * @return T
     *
     * @throws HttpException 404 when it does not exist, 409 when a changed value must be unique and is stored already
     * @throws ModelException when the function returns a model of another id
     */
    public function change(int $id, Closure $change): object
    {
        $row = $this->table->change($id, fn(array $row): array => $this->changes($row, $change))
            ?? throw $this->notFound($id);

        return $this->build($row);
    }

    /**
     * The values that the change gives the model of the row.
     *
     * @param array<array-key, mixed> $row
     * @param Closure(T): T $change
     *
     * @return array<string, mixed>
     */
    private function changes(array $row, Closure $change): array
    {
        $model = $this->build($row);
        $before = $this->hydrator->row($model);

        return $this->hydrator->changes($before, $change($model));
    }

    /**
     * @throws HttpException 404 when it does not exist
     */
    public function delete(int $id): void
    {
        if (!$this->table->delete($id)) {
            throw $this->notFound($id);
        }
    }

    /**
     * @param Input|array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function values(Input|array $values): array
    {
        return $values instanceof Input ? $values->all() : $values;
    }

    /**
     * @param array<array-key, mixed> $row
     *
     * @return T
     */
    private function build(array $row): object
    {
        return $this->hydrator->hydrate($row);
    }

    private function notFound(int $id): HttpException
    {
        return new HttpException(404, sprintf('%s %d does not exist.', $this->name, $id));
    }
}
