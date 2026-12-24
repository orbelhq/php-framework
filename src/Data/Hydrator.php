<?php

declare(strict_types=1);

namespace Orbel\Data;

use BackedEnum;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Orbel\Codec\Json;
use ReflectionClass;
use ReflectionEnum;
use ReflectionNamedType;
use ReflectionProperty;
use TypeError;
use ValueError;

/**
 * Turns a row into a model ({@see Model}): keys match its public properties by name, set without a constructor. Dates
 * (`DateTimeImmutable`, in UTC), backed enums and JSON arrays are converted from text. Integers, floats and booleans
 * follow the conversion that PHP gives a typed property set by reflection, such as `"7"` to `7`, except that a number
 * with a fraction is refused for an integer. A field that allows null may be missing from the row. The class and the
 * conversion of each of its fields are read once, for all the rows of a hydrator.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 *
 * @template T of object
 */
final readonly class Hydrator
{
    /** @var ReflectionClass<T> */
    private ReflectionClass $reflection;

    /** @var list<ReflectionProperty> */
    private array $fields;

    /** @var array<string, (Closure(mixed): mixed)|null> the conversion of each field, by name; null keeps its value */
    private array $casts;

    /** @var list<string> the fields whose value no other row has */
    public array $unique;

    /** Whether the domain gives the id, a text such as a UUID, rather than the table. */
    public bool $hasTextId;

    /**
     * @param class-string<T> $class
     */
    public function __construct(private string $class)
    {
        $this->reflection = new ReflectionClass($class);
        $this->fields = Fields::of($this->reflection);
        $name = static fn(ReflectionProperty $field): string => $field->getName();
        $this->unique = array_values(array_map($name, array_filter(
            $this->fields,
            static fn(ReflectionProperty $field): bool => $field->getAttributes(Unique::class) !== [],
        )));
        $isTextId = static fn(ReflectionProperty $field): bool => $field->getName() === 'id'
            && (string) $field->getType() === 'string';
        $this->hasTextId = array_any($this->fields, $isTextId);
        $this->casts = array_combine(array_map($name, $this->fields), array_map(self::castOf(...), $this->fields));
    }

    public function hasField(string $name): bool
    {
        return array_key_exists($name, $this->casts);
    }

    /**
     * @param array<array-key, mixed> $row
     *
     * @return T
     *
     * @throws ModelException when a field is missing or cannot be converted
     */
    public function hydrate(array $row): object
    {
        $model = $this->reflection->newInstanceWithoutConstructor();

        foreach ($this->fields as $field) {
            $this->fill($model, $field, $row);
        }

        return $model;
    }

    /**
     * Sets the field from the row, converted; null when the row leaves out a field that allows null.
     *
     * @param T $model
     * @param array<array-key, mixed> $row
     *
     * @throws ModelException when the field is missing or does not fit its type
     */
    private function fill(object $model, ReflectionProperty $field, array $row): void
    {
        try {
            $field->setValue($model, $this->value($field, $row));
        } catch (TypeError $error) {
            throw ModelException::invalid($this->class, $error);
        }
    }

    /**
     * @param array<array-key, mixed> $row
     *
     * @throws ModelException when the field is missing or cannot be converted
     */
    private function value(ReflectionProperty $field, array $row): mixed
    {
        $name = $field->getName();

        return match (true) {
            array_key_exists($name, $row) => $this->convert($name, $row[$name]),
            Fields::allowsNull($field) => null,
            default => throw ModelException::missing($this->class, $name),
        };
    }

    private function convert(string $name, mixed $value): mixed
    {
        $cast = $this->casts[$name] ?? null;

        return $cast === null ? $value : self::converted($name, $cast, $value);
    }

    /**
     * The value through the conversion of its field; null stays null.
     *
     * @param Closure(mixed): mixed $cast
     *
     * @throws ModelException when the value cannot be converted
     */
    private static function converted(string $name, Closure $cast, mixed $value): mixed
    {
        try {
            return $value === null ? null : $cast($value);
        } catch (Exception|TypeError|ValueError $error) {
            $message = sprintf('The field "%s" cannot be converted: %s', $name, $error->getMessage());

            throw new ModelException($message, 0, $error);
        }
    }

    /**
     * @return (Closure(mixed): mixed)|null
     */
    private static function castOf(ReflectionProperty $field): ?Closure
    {
        $type = $field->getType();

        return $type instanceof ReflectionNamedType ? self::cast($type->getName()) : null;
    }

    /**
     * The conversion of a field of this type, or null when its value is kept as it is.
     *
     * @return (Closure(mixed): mixed)|null
     */
    private static function cast(string $type): ?Closure
    {
        $casts = [
            'int' => self::integer(...),
            'array' => self::decoded(...),
            DateTimeImmutable::class => self::date(...),
        ];

        return $casts[$type] ?? self::enumCast($type);
    }

    /**
     * @return (Closure(mixed): mixed)|null
     */
    private static function enumCast(string $type): ?Closure
    {
        return is_subclass_of($type, BackedEnum::class) ? self::backed($type) : null;
    }

    /**
     * A number with a fraction is refused: PHP would drop the fraction of `7.5` given to an `int` parameter.
     */
    private static function integer(mixed $value): mixed
    {
        return is_numeric($value) && fmod((float) $value, 1.0) !== 0.0
            ? throw new ValueError('the number is not an integer')
            : $value;
    }

    private static function decoded(mixed $value): mixed
    {
        return is_string($value) ? Json::parse($value) : $value;
    }

    private static function date(mixed $value): mixed
    {
        return is_string($value) ? new DateTimeImmutable($value, new DateTimeZone('UTC')) : $value;
    }

    /**
     * The conversion to a case of a backed enum: SQL drivers can give the integer of an `int` enum as text, such
     * as `"2"`.
     *
     * @param class-string<BackedEnum> $enum
     *
     * @return Closure(mixed): mixed
     */
    private static function backed(string $enum): Closure
    {
        $isInt = (string) new ReflectionEnum($enum)->getBackingType() === 'int';

        return static fn(mixed $value): mixed => is_int($value) || is_string($value)
            ? self::enumCase($enum, $isInt, $value)
            : $value;
    }

    /**
     * @param class-string<BackedEnum> $enum
     */
    private static function enumCase(string $enum, bool $isInt, int|string $value): BackedEnum
    {
        return $enum::from($isInt && is_numeric($value) ? (int) $value : $value);
    }
}
