<?php

declare(strict_types=1);

namespace Orbel\Validation;

use Orbel\Http\Date;

/**
 * The formats a text field may ask for: `email`, `url`, `date`, `datetime` and `uuid`, and the numbers of `numeric`.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Formats
{
    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i';

    /** A date and time of RFC 3339 with its offset: `2026-12-31T20:00:00Z`, `2026-12-31T20:00:00.5+01:00`. */
    private const string DATETIME = '/^(\d{4}-\d{2}-\d{2})T([01]\d|2[0-3])(:[0-5]\d){2}(\.\d+)?'
        . '(Z|[+-]([01]\d|2[0-3]):[0-5]\d)\z/i';

    /**
     * Whether the text has the format of the rule; any rule but the four others asks for a UUID.
     */
    public static function matches(string $rule, string $value): bool
    {
        $formats = [
            'email' => self::isEmail(...),
            'url' => self::isUrl(...),
            'date' => self::isDate(...),
            'datetime' => self::isDatetime(...),
        ];

        return ($formats[$rule] ?? self::isUuid(...))($value);
    }

    /**
     * The integer that digits write, with an optional `-` and leading zeros (`007` is 7), or null for any other
     * text and beyond 64 bits, where `(int)` would give `PHP_INT_MAX` instead.
     */
    public static function integer(string $value): ?int
    {
        $digits = preg_replace(['/^(-?)0+(?=[0-9])/', '/^-0\z/'], ['$1', '0'], $value);

        return (string) (int) $digits === $digits ? (int) $digits : null;
    }

    /**
     * A string of valid UTF-8 with no NUL character: a database would cut or refuse a NUL, and a JSON answer cannot
     * hold text that is not UTF-8.
     */
    public static function isText(mixed $value): bool
    {
        return is_string($value) && mb_check_encoding($value, 'UTF-8') && !str_contains($value, "\0");
    }

    /**
     * An integer, or a float that is neither infinite nor NaN.
     */
    public static function isNumber(mixed $value): bool
    {
        return is_int($value) || (is_float($value) && is_finite($value));
    }

    private static function isEmail(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    private static function isUrl(string $value): bool
    {
        return preg_match('#^https?://#i', $value) === 1 && filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    private static function isDate(string $value): bool
    {
        return Date::parse($value) !== null;
    }

    private static function isDatetime(string $value): bool
    {
        return preg_match(self::DATETIME, $value, $match) === 1 && Date::parse($match[1]) !== null;
    }

    private static function isUuid(string $value): bool
    {
        return preg_match(self::UUID, $value) === 1;
    }
}
