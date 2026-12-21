<?php

declare(strict_types=1);

namespace Orbel\Data;

use BackedEnum;
use Closure;
use DateTimeImmutable;
use Exception;
use Orbel\Http\Json;
use ReflectionClass;
use ReflectionEnum;
use ReflectionNamedType;
use ReflectionParameter;
use TypeError;
use ValueError;

/**
 * Turns a row into a model: keys match the constructor parameters by name. Dates (`DateTimeImmutable`), backed
 * enums and JSON arrays are converted from text, so a model reads the same from a JSON file and from SQL. Integers,
 * floats and booleans follow the conversion PHP gives the arguments of a constructor, such as `"7"` to `7`, except
 * that a number with a fraction is refused for an integer. The class and the conversion of each of its fields are
 * read once, for all the rows of a hydrator.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 *
 * @template T of object
 */
final readonly class Hydrator
{
    /** @var ReflectionClass<T> */
    private ReflectionClass $reflection;

    /** @var list<ReflectionParameter> */
    private array $parameters;

    /** @var array<string, (Closure(mixed): mixed)|null> the conversion of each field, by name; null keeps its value */
    private array $casts;

    /**
     * @param class-string<T> $class
     */
    public function __construct(private string $class)
    {
        $this->reflection = new ReflectionClass($class);
        $this->parameters = $this->reflection->getConstructor()?->getParameters() ?? [];
        $name = static fn(ReflectionParameter $parameter): string => $parameter->getName();
        $names = array_map($name, $this->parameters);
        $this->casts = array_combine($names, array_map(self::castOf(...), $this->parameters));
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
        $argument = fn(ReflectionParameter $parameter): array => $this->argument($parameter, $row);

        return $this->instantiate(array_merge(...array_map($argument, $this->parameters)));
    }

    /**
     * The argument of a parameter, by name, converted from the row; none when the row leaves out a parameter that
     * has a default value.
     *
     * @param array<array-key, mixed> $row
     *
     * @return array<string, mixed>
     *
     * @throws ModelException when the field is missing or cannot be converted
     */
    private function argument(ReflectionParameter $parameter, array $row): array
    {
        $name = $parameter->getName();

        return match (true) {
            array_key_exists($name, $row) => [$name => $this->convert($name, $row[$name])],
            $parameter->isDefaultValueAvailable() => [],
            default => throw ModelException::missing($this->class, $name),
        };
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return T
     *
     * @throws ModelException when an argument does not fit its parameter
     */
    private function instantiate(array $arguments): object
    {
        try {
            return $this->reflection->newInstanceArgs($arguments);
        } catch (TypeError $error) {
            throw ModelException::invalid($this->class, $error);
        }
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
    private static function castOf(ReflectionParameter $parameter): ?Closure
    {
        $type = $parameter->getType();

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
        return is_string($value) ? new DateTimeImmutable($value) : $value;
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
