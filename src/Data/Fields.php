<?php

declare(strict_types=1);

namespace Orbel\Data;

use ReflectionClass;
use ReflectionProperty;

/**
 * The fields of a model ({@see Model}): its public properties that belong to each instance.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Fields
{
    /**
     * @template T of object
     *
     * @param ReflectionClass<T> $model
     *
     * @return list<ReflectionProperty>
     */
    public static function of(ReflectionClass $model): array
    {
        $instance = static fn(ReflectionProperty $property): bool => !$property->isStatic();

        return array_values(array_filter($model->getProperties(ReflectionProperty::IS_PUBLIC), $instance));
    }

    /**
     * Whether the field may be null, and so left out of a row: a field without a type may.
     */
    public static function allowsNull(ReflectionProperty $field): bool
    {
        return $field->getType()?->allowsNull() ?? true;
    }
}
