<?php

declare(strict_types=1);

namespace Orbel\Http;

use JsonSerializable;
use LogicException;
use Orbel\Domain\Paginated;
use Override;

/**
 * The JSON shape of a model, the public contract of the API. A resource only lists its fields:
 *
 * ```php
 * // @extends Resource<User>
 * final class UserResource extends Resource
 * {
 *     private const array FIELDS = ['id', 'email'];
 *
 *     public function toArray(): array
 *     {
 *         return $this->only(self::FIELDS);
 *     }
 * }
 *
 * return UserResource::make($user);
 * return UserResource::collection($this->users->paginate($page));
 * ```
 *
 * `$this->email` reads the property of the model, also available as `$this->model`. A computed field stays written
 * out: `return [...$this->only(self::FIELDS), 'total' => $this->price * $this->quantity];`.
 *
 * @template T of object
 *
 * @mixin T
 */
abstract class Resource implements JsonSerializable
{
    /** @var array<array-key, mixed> the public properties of the model, read once */
    private readonly array $properties;

    /**
     * @param T $model
     */
    final public function __construct(protected readonly object $model)
    {
        $this->properties = get_object_vars($model);
    }

    /**
     * @param T $model
     */
    public static function make(object $model): static
    {
        return new static($model);
    }

    /**
     * Wraps each model of a page, which keeps its pagination, or of a list.
     *
     * @param Paginated<T>|list<T> $models
     *
     * @return ($models is Paginated<T> ? Paginated<static> : list<static>)
     */
    public static function collection(Paginated|array $models): Paginated|array
    {
        if ($models instanceof Paginated) {
            return $models->map(static fn(object $model): static => new static($model));
        }

        return array_map(static fn(object $model): static => new static($model), $models);
    }

    /**
     * The JSON fields of the resource. Keys are snake_case.
     *
     * @return array<string, mixed>
     */
    abstract public function toArray(): array;

    /**
     * A resource renders wherever the body holds it: as the whole of it, in a list, or in a field of another one.
     */
    #[Override]
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    /**
     * The listed properties of the model, keyed by their name, in the order of the list. A name is checked when the
     * resource renders, not by PHPStan as `$this->name` is: a test that renders the resource finds a wrong one.
     *
     * @param list<string> $fields
     *
     * @return array<string, mixed>
     *
     * @throws LogicException when the model has no public property of one of the names
     */
    final protected function only(array $fields): array
    {
        return array_combine($fields, array_map($this->__get(...), $fields));
    }

    /**
     * Reads a property of the model: the only magic method of Orbel, read-only. The properties are those the model
     * had when the resource was made, read once; a later change to a mutable model shows only through `$this->model`.
     */
    public function __get(string $name): mixed
    {
        return array_key_exists($name, $this->properties)
            ? $this->properties[$name]
            : throw new LogicException(sprintf('%s has no public property $%s.', $this->model::class, $name));
    }
}
