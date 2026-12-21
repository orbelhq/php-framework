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

    /** @var array<string, Closure(mixed): mixed> the conversion of each typed field, by name */
    private array $casts;

    /**
     * @param class-string<T> $class
     */
    public function __construct(private string $class)
    {
        $this->reflection = new ReflectionClass($class);
        $this->parameters = $this->reflection->getConstructor()?->getParameters() ?? [];
        $casts = [];

        foreach ($this->parameters as $parameter) {
            $type = $parameter->getType();
            $cast = $type instanceof ReflectionNamedType ? self::cast($type->getName()) : null;

            if ($cast !== null) {
                $casts[$parameter->getName()] = $cast;
            }
        }

        $this->casts = $casts;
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
        $arguments = [];

        foreach ($this->parameters as $parameter) {
            $name = $parameter->getName();

            if (array_key_exists($name, $row)) {
                $arguments[$name] = $this->convert($name, $row[$name]);
            } elseif (!$parameter->isDefaultValueAvailable()) {
                throw ModelException::missing($this->class, $name);
            }
        }

        try {
            return $this->reflection->newInstanceArgs($arguments);
        } catch (TypeError $error) {
            throw ModelException::invalid($this->class, $error);
        }
    }

    private function convert(string $name, mixed $value): mixed
    {
        $cast = $this->casts[$name] ?? null;

        if ($value === null || $cast === null) {
            return $value;
        }

        try {
            return $cast($value);
        } catch (Exception|TypeError|ValueError $error) {
            $message = sprintf('The field "%s" cannot be converted: %s', $name, $error->getMessage());

            throw new ModelException($message, 0, $error);
        }
    }

    /**
     * The conversion of a field of this type, or null when its value is kept as it is.
     *
     * @return (Closure(mixed): mixed)|null
     */
    private static function cast(string $type): ?Closure
    {
        return match (true) {
            $type === 'int' => static fn(mixed $value): mixed => is_numeric($value) && fmod((float) $value, 1.0) !== 0.0
                ? throw new ValueError('the number is not an integer')
                : $value,
            $type === 'array' => static fn(mixed $value): mixed => is_string($value) ? Json::parse($value) : $value,
            $type === DateTimeImmutable::class
                => static fn(mixed $value): mixed => is_string($value) ? new DateTimeImmutable($value) : $value,
            is_subclass_of($type, BackedEnum::class) => self::backed($type),
            default => null,
        };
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
            ? $enum::from($isInt && is_numeric($value) ? (int) $value : $value)
            : $value;
    }
}
