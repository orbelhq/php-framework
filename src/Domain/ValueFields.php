<?php

declare(strict_types=1);

namespace Orbel\Domain;

use LogicException;
use ReflectionClass;

/** @internal */
final class ValueFields
{
    /** @var array<class-string, array<string, string>> as many as the project has values */
    private static array $names = [];

    /** @return non-empty-array<string, mixed> what its constructor received, by field */
    public static function of(ValueObject $value): array
    {
        $fields = self::shown($value);

        if ($fields === [] || !self::canShow($value)) {
            throw new LogicException(
                $value::class . ' hides a field of its constructor, or has none. '
                . 'Give it public ones, so that the core can write it (C27).',
            );
        }

        return $fields;
    }

    public static function canShow(ValueObject $value): bool
    {
        $fields = self::shown($value);

        return $fields !== [] && count($fields) === count(self::$names[$value::class] ?? []);
    }

    /** @return array<string, mixed> */
    private static function shown(ValueObject $value): array
    {
        $names = self::$names[$value::class] ?? throw UnknownClass::named($value::class);

        return array_intersect_key(get_object_vars($value), $names);
    }

    /** @param list<class-string> $classes among them, the values that the requests of a project store or show */
    public static function readAtTheStart(array $classes): void
    {
        foreach ($classes as $class) {
            if (is_subclass_of($class, ValueObject::class)) {
                $received = new ReflectionClass($class)->getConstructor()?->getParameters() ?? [];
                self::$names[$class] = array_column($received, 'name', 'name');
            }
        }
    }
}
