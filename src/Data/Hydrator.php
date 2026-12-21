<?php

declare(strict_types=1);

namespace Orbel\Data;

use BackedEnum;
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
 * Turns a row into a model: keys match the constructor parameters by name. Integers, floats,
 * booleans, dates (`DateTimeImmutable`), backed enums and JSON arrays are converted, so a model
 * reads the same from a JSON file and from SQL. The class is read once, for all the rows of a hydrator.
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

    /**
     * @param class-string<T> $class
     */
    public function __construct(private string $class)
    {
        $this->reflection = new ReflectionClass($class);
        $this->parameters = $this->reflection->getConstructor()?->getParameters() ?? [];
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
                $arguments[$name] = self::convert($parameter, $row[$name]);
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

    private static function convert(ReflectionParameter $parameter, mixed $value): mixed
    {
        $type = $parameter->getType();

        if ($value === null || !$type instanceof ReflectionNamedType) {
            return $value;
        }

        try {
            return self::cast($type->getName(), $value);
        } catch (Exception|TypeError|ValueError $error) {
            $message = sprintf('The field "%s" cannot be converted: %s', $parameter->getName(), $error->getMessage());

            throw new ModelException($message, 0, $error);
        }
    }

    /**
     * @throws Exception|TypeError|ValueError when the value does not fit the type
     */
    private static function cast(string $name, mixed $value): mixed
    {
        return match (true) {
            $name === 'int' && is_numeric($value) => (int) $value,
            $name === 'float' && is_numeric($value) => (float) $value,
            $name === 'bool' && is_scalar($value) => (bool) $value,
            $name === 'array' && is_string($value) => Json::parse($value),
            $name === DateTimeImmutable::class && is_string($value) => new DateTimeImmutable($value),
            is_subclass_of($name, BackedEnum::class) && (is_int($value) || is_string($value))
                => $name::from(self::backing($name, $value)),
            default => $value,
        };
    }

    /**
     * The value of a backed enum case: SQL drivers can give the integer of an `int` enum as text, such as `"2"`.
     *
     * @param class-string<BackedEnum> $enum
     */
    private static function backing(string $enum, int|string $value): int|string
    {
        $isInt = (string) new ReflectionEnum($enum)->getBackingType() === 'int';

        return $isInt && is_numeric($value) ? (int) $value : $value;
    }
}
