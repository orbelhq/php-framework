<?php

declare(strict_types=1);

namespace Orbel\Data;

use Attribute;

/**
 * Marks a model: a class with no constructor whose public typed properties are its fields, filled from a row by
 * name. A field that allows null may be left out of the row; any other is required. PHPStan, with the Orbel
 * extension, knows that its readonly properties are initialized.
 *
 * ```php
 * #[Model]
 * final readonly class User
 * {
 *     public int $id;
 *     public string $email;
 *     public ?string $site;
 * }
 * ```
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Model
{
    /**
     * Builds a model from its fields, converted as a row read from a table is.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     * @param array<array-key, mixed> $fields the fields by name, such as a row
     *
     * @return T
     *
     * @throws ModelException when a field is missing or cannot be converted
     */
    public static function make(string $class, array $fields): object
    {
        return new Hydrator($class)->hydrate($fields);
    }
}
