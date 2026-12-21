<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

/**
 * Reads a value deep in a decoded JSON document by its dotted path, such as `paths./users.get.summary`.
 */
final class JsonPath
{
    /**
     * The value at the path, or null when a key on the way is missing or not an object.
     */
    public static function at(mixed $value, string $path): mixed
    {
        return array_reduce(explode('.', $path), self::step(...), $value);
    }

    private static function step(mixed $value, string $key): mixed
    {
        return is_array($value) ? $value[$key] ?? null : null;
    }
}
