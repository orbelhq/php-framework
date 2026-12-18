<?php

declare(strict_types=1);

namespace Orbel\Data;

/**
 * Turns a readonly class into a model: built from an array, copied with changes, rendered as JSON.
 *
 * Keys may be snake_case (`created_at`) or match the constructor parameter (`createdAt`).
 * Use it in a class that implements {@see \Orbel\Http\JsonResource} to return the model from a controller.
 */
trait Model
{
    /**
     * Builds the model from an array, such as a decoded JSON row, a SQL row or validated input.
     *
     * @param array<array-key, mixed> $data
     *
     * @throws ModelException when a required field is missing or has the wrong type
     */
    public static function from(array $data): static
    {
        $model = Hydrator::hydrate(static::class, $data);
        assert($model instanceof static);

        return $model;
    }

    /**
     * Returns a copy of the model with the given fields changed.
     *
     * @param array<array-key, mixed> $changes
     *
     * @throws ModelException when a changed field has the wrong type
     */
    public function with(array $changes): static
    {
        return static::from([...Hydrator::extract($this), ...$changes]);
    }

    /**
     * The public properties of the model, with snake_case keys.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return Hydrator::export($this);
    }
}
