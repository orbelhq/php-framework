<?php

declare(strict_types=1);

namespace Orbel\Data;

use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionObject;
use ReflectionParameter;
use ReflectionProperty;
use TypeError;
use ValueError;

/**
 * Maps arrays to constructor parameters and public properties to arrays.
 *
 * @internal used by {@see Model}
 */
final class Hydrator
{
    /**
     * @param class-string $class
     * @param array<array-key, mixed> $data
     *
     * @throws ModelException
     */
    public static function hydrate(string $class, array $data): object
    {
        $reflection = new ReflectionClass($class);
        try {
            return $reflection->newInstanceArgs(self::arguments($reflection, $data));
        } catch (ModelException $error) {
            throw $error;
        } catch (TypeError|ValueError|Exception $error) {
            throw ModelException::invalid($class, $error);
        }
    }

    /**
     * @param ReflectionClass<object> $reflection
     * @param array<array-key, mixed> $data
     *
     * @return array<string, mixed>
     *
     * @throws ModelException
     */
    private static function arguments(ReflectionClass $reflection, array $data): array
    {
        $arguments = [];
        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            $name = $parameter->getName();
            $key = array_key_exists($name, $data) ? $name : self::snake($name);
            if (array_key_exists($key, $data)) {
                $arguments[$name] = self::cast($parameter, $data[$key]);
            } elseif (!$parameter->isDefaultValueAvailable()) {
                throw ModelException::missing($reflection->getName(), $name);
            }
        }

        return $arguments;
    }

    /**
     * Turns JSON and SQL values into the declared type: a date string into a date, a scalar into a
     * backed enum, an array into a nested model. Any other value is passed as it is.
     */
    private static function cast(ReflectionParameter $parameter, mixed $value): mixed
    {
        $type = $parameter->getType();
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return $value;
        }

        $class = $type->getName();
        if (is_string($value) && is_a($class, DateTimeInterface::class, true)) {
            return new DateTimeImmutable($value);
        }

        if ((is_string($value) || is_int($value)) && is_a($class, BackedEnum::class, true)) {
            return $class::from($value);
        }

        if (is_array($value) && class_exists($class) && method_exists($class, 'from')) {
            return self::hydrate($class, $value);
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    public static function extract(object $model): array
    {
        $values = [];
        foreach (self::publicProperties($model) as $property) {
            $values[$property->getName()] = $property->getValue($model);
        }

        return $values;
    }

    /**
     * @return array<string, mixed>
     */
    public static function export(object $model): array
    {
        $values = [];
        foreach (self::extract($model) as $name => $value) {
            $values[self::snake($name)] = $value;
        }

        return $values;
    }

    public static function snake(string $name): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }

    /**
     * @return list<ReflectionProperty>
     */
    private static function publicProperties(object $model): array
    {
        $properties = (new ReflectionObject($model))->getProperties(ReflectionProperty::IS_PUBLIC);

        return array_values(array_filter($properties, static fn(ReflectionProperty $property): bool => !$property->isStatic()));
    }
}
