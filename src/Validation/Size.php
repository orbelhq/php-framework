<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Psr\Http\Message\UploadedFileInterface;

/**
 * The size that `min` and `max` compare, and its unit in a message.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Size
{
    /** The rules that compare a size. */
    public const array RULES = ['min', 'max'];

    /** A `max` or `min` of a file counts kilobytes. */
    private const int BYTES_PER_KILOBYTE = 1024;

    /** The unit of a size, by the type of its value; a number has none. */
    private const array UNITS = ['string' => 'characters', 'array' => 'items'];

    /**
     * The length of a text, the value of a number, the count of an array or the kilobytes of a file; null for any
     * other value.
     */
    public static function of(mixed $value): int|float|null
    {
        return match (true) {
            is_string($value) => mb_strlen($value),
            is_array($value) => count($value),
            default => self::magnitude($value),
        };
    }

    public static function unit(mixed $value): string
    {
        return $value instanceof UploadedFileInterface ? 'KB' : self::UNITS[get_debug_type($value)] ?? '';
    }

    private static function magnitude(mixed $value): int|float|null
    {
        return is_int($value) || is_float($value) ? $value : self::kilobytes($value);
    }

    private static function kilobytes(mixed $value): ?int
    {
        return $value instanceof UploadedFileInterface
            ? (int) ceil(($value->getSize() ?? 0) / self::BYTES_PER_KILOBYTE)
            : null;
    }
}
