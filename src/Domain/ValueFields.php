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
        $names = self::$names[$value::class] ?? throw UnknownClass::named($value::class);
        $fields = array_intersect_key(get_object_vars($value), $names);

        if ($fields === [] || count($fields) !== count($names)) {
            throw new LogicException(
                $value::class . ' hides a field of its constructor, or has none. '
                . 'Give it public ones, so that the core can write it (C27).',
            );
        }

        return $fields;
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
