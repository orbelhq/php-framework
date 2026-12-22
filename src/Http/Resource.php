<?php

declare(strict_types=1);

namespace Orbel\Http;

use LogicException;

/**
 * The JSON shape of a model, the public contract of the API. A resource only lists its fields:
 *
 * ```php
 * // @extends Resource<User>
 * final class UserResource extends Resource
 * {
 *     public function toArray(): array
 *     {
 *         return ['id' => $this->id, 'email' => $this->email];
 *     }
 * }
 *
 * return UserResource::make($user);
 * return UserResource::collection($this->users->paginate($page));
 * ```
 *
 * `$this->email` reads the property of the model, also available as `$this->model`.
 *
 * @template T of object
 *
 * @mixin T
 */
abstract class Resource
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
