<?php

declare(strict_types=1);

namespace Orbel\Validation;

use InvalidArgumentException;
use ReflectionClass;
use ReflectionProperty;
use stdClass;

/**
 * Reads the input of a route as its params. The class, its fields and their rules are read once, at the start.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class ParamsReader
{
    /** @var list<Field> */
    public array $fields;

    /**
     * @param class-string<Params> $class
     *
     * @throws InvalidArgumentException when a property has a type that no input can have
     */
    public function __construct(private string $class)
    {
        $params = new ReflectionClass($class);
        $isPartial = $params->getAttributes(Partial::class) !== [];
        $this->fields = array_map(
            static fn(ReflectionProperty $property): Field => new Field($property, $isPartial),
            $params->getProperties(ReflectionProperty::IS_PUBLIC),
        );
    }

    /**
     * The params of the values sent. A value that no field names is left out.
     *
     * @param array<array-key, mixed> $values
     * @param bool $isText whether the values are text, from a query or a form
     *
     * @throws ValidationException with every wrong field
     */
    public function read(array $values, bool $isText): Params
    {
        $refusals = new Refusals();
        $params = $this->fill($values, new Place($refusals, $isText));

        return $params ?? throw new ValidationException($refusals->messages);
    }

    /**
     * The params, or null once a value of the input is refused.
     *
     * @param array<array-key, mixed> $values
     */
    public function fill(array $values, Place $place): ?Params
    {
        $given = array_column(array_filter($this->fields, static fn(Field $field): bool => $field->hasDefault), 'name');
        $read = [];

        foreach ($this->fields as $field) {
            if (array_key_exists($field->name, $values)) {
                $read[$field->name] = $field->read($values[$field->name], $place->at($field->name));
            } elseif ($field->isRequired) {
                $place->at($field->name)->refuse('is required');
            }
        }

        return $place->isRefused() ? null : $this->class::filled([...$given, ...array_keys($read)], $read);
    }

    public function takesFiles(): bool
    {
        return array_any($this->fields, static fn(Field $field): bool => $field->isFile());
    }

    /**
     * The JSON schema of the params.
     *
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        $names = array_map(static fn(Field $field): string => $field->name, $this->fields);
        $schemas = array_map(static fn(Field $field): array => $field->schema(), $this->fields);
        $required = array_filter($this->fields, static fn(Field $field): bool => $field->isRequired);

        return ['type' => 'object', 'properties' => $names === [] ? new stdClass() : array_combine($names, $schemas)]
            + ($required === [] ? [] : ['required' => array_column($required, 'name')]);
    }
}
