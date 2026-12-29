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
        $names = self::$names[$value::class] ??= self::names($value);
        $fields = array_intersect_key(get_object_vars($value), $names);

        if ($fields === [] || count($fields) !== count($names)) {
            throw new LogicException(
                $value::class . ' hides a field of its constructor, or has none. '
                . 'Give it public ones, so that the kernel can write it (C27).',
            );
        }

        return $fields;
    }

    /** @return array<string, string> */
    private static function names(ValueObject $value): array
    {
        $received = new ReflectionClass($value)->getConstructor()?->getParameters() ?? [];

        return array_column($received, 'name', 'name');
    }
}
