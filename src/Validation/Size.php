<?php

declare(strict_types=1);

namespace Orbel\Validation;

/**
 * The size used by `min` and `max`: string length, number value or array count.
 */
final class Size
{
    public static function of(mixed $value): int|float|null
    {
        return match (true) {
            is_string($value) => mb_strlen($value),
            is_int($value), is_float($value) => $value,
            is_array($value) => count($value),
            default => null,
        };
    }

    public static function unit(mixed $value): string
    {
        return match (true) {
            is_string($value) => 'characters',
            is_array($value) => 'items',
            default => '',
        };
    }
}
