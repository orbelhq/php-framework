<?php

declare(strict_types=1);

namespace Orbel\Validation;

use IteratorAggregate;
use Override;
use ReflectionClass;
use Traversable;

/**
 * The input of a route: a class whose public typed properties are the fields that a client sends, with their rules as
 * attributes. A controller names it by its type, and gets it already checked:
 *
 * ```php
 * final class CreateUserParams extends Params
 * {
 *     #[Email, Max(254)]
 *     public string $email;
 *
 *     #[Min(1), Max(80)]
 *     public string $name;
 *
 *     public ?string $phone = null;
 * }
 *
 * #[Partial]
 * final class UpdateUserParams extends Params
 * {
 *     #[Min(1), Max(80)]
 *     public string $name;
 * }
 * ```
 *
 * A property without a default value is required, and one whose type allows null takes `null`. A `GET` and a `DELETE`
 * read the query of the URL, any other method the JSON body, or a form when a property is an uploaded file.
 *
 * The params are also the list of their fields, for a table: `$table->create([...$params, 'active' => true])`.
 *
 * @implements IteratorAggregate<string, mixed>
 */
abstract class Params implements IteratorAggregate
{
    /** @var list<string> the fields that have a value */
    private array $given = [];

    final private function __construct() {}

    /**
     * The params of these values, checked as those of a request: a seed or another domain calls a service with them.
     *
     * @param array<string, mixed> $values
     *
     * @throws ValidationException when a value breaks a rule
     */
    final public static function of(array $values): static
    {
        $params = new ParamsReader(static::class)->read($values, false);
        assert($params instanceof static);

        return $params;
    }

    /**
     * The params with these values, by field, which its reader checked.
     *
     * @internal
     *
     * @param list<string> $given the fields that have a value
     * @param array<string, mixed> $values those that the client sent
     */
    final public static function filled(array $given, array $values): static
    {
        $class = new ReflectionClass(static::class);
        $params = new static();
        $params->given = $given;

        foreach ($values as $name => $value) {
            $class->getProperty($name)->setValue($params, $value);
        }

        return $params;
    }

    /**
     * The fields that have a value: all of them, or only those that the client sent in {@see Partial} params.
     */
    #[Override]
    final public function getIterator(): Traversable
    {
        foreach (array_intersect_key(get_object_vars($this), array_flip($this->given)) as $name => $value) {
            yield $name => $value;
        }
    }
}
