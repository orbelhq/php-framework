<?php

declare(strict_types=1);

namespace Orbel\Data;

use Orbel\Domain\NotFoundException;
use Orbel\Domain\Page;
use Orbel\Domain\Paginated;
use Orbel\Domain\RefusedException;
use Orbel\Http\Input;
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
 * `update()` and `delete()` throw a `NotFoundException` when the id does not exist, a `404` for the client.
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
     * @throws NotFoundException when it does not exist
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
     *
     * @throws RefusedException when a constraint of the table refuses it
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
     * @throws NotFoundException when it does not exist
     * @throws RefusedException when a constraint of the table refuses it
     */
    public function update(int $id, Input|array $values): object
    {
        $row = $this->table->update($id, self::values($values)) ?? throw $this->notFound($id);

        return $this->build($row);
    }

    /**
     * @throws NotFoundException when it does not exist
     * @throws RefusedException when a constraint of the table refuses it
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

    private function notFound(int $id): NotFoundException
    {
        return new NotFoundException(sprintf('%s %d does not exist.', $this->name, $id));
    }
}
