<?php

declare(strict_types=1);

namespace Orbel\Data;

use Orbel\Http\Page;
use Orbel\Http\Paginated;
use ReflectionClass;
use TypeError;

/**
 * Stores one model in its table (a JSON file, or SQL with `ORBEL_STORAGE=database`). A project repository only names its model:
 *
 * ```php
 * // @extends Repository<User>
 * final class UserRepository extends Repository
 * {
 *     protected string $model = User::class;
 * }
 * ```
 *
 * The table is named after the model: `User` is stored in `users`.
 *
 * @template T of object
 */
abstract class Repository
{
    /** @var class-string<T> */
    protected string $model;

    private Table $table;

    public function __construct(Storage $storage)
    {
        $name = (new ReflectionClass($this->model))->getShortName();
        $this->table = $storage->table(strtolower($name) . 's');
    }

    /**
     * @return T|null
     */
    public function find(int $id): ?object
    {
        $row = $this->table->find($id);

        return $row === null ? null : $this->build($row);
    }

    /**
     * Returns one page of models, ordered by id.
     *
     * @return Paginated<T>
     */
    public function paginate(Page $page): Paginated
    {
        return $this->table->page($page)->map($this->build(...));
    }

    /**
     * Stores a new row, such as validated input, and returns it as a model.
     *
     * @param array<string, mixed> $values
     *
     * @return T
     */
    public function create(array $values): object
    {
        return $this->build($this->table->insert($values));
    }

    /**
     * Changes the given fields of a model and returns it, or null when it does not exist.
     *
     * @param array<string, mixed> $values
     *
     * @return T|null
     */
    public function update(int $id, array $values): ?object
    {
        $row = $this->table->update($id, $values);

        return $row === null ? null : $this->build($row);
    }

    public function delete(int $id): bool
    {
        return $this->table->delete($id);
    }

    /**
     * Builds the model from a row: keys match the constructor parameters.
     *
     * @param array<string, mixed> $row
     *
     * @return T
     *
     * @throws ModelException when a required field is missing or has the wrong type
     */
    private function build(array $row): object
    {
        $class = new ReflectionClass($this->model);
        $arguments = [];

        foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
            $name = $parameter->getName();

            if (array_key_exists($name, $row)) {
                $arguments[$name] = $row[$name];
            } elseif (!$parameter->isDefaultValueAvailable()) {
                throw ModelException::missing($this->model, $name);
            }
        }

        try {
            return $class->newInstanceArgs($arguments);
        } catch (TypeError $error) {
            throw ModelException::invalid($this->model, $error);
        }
    }
}
