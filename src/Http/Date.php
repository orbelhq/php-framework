<?php

declare(strict_types=1);

namespace Orbel\Http;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A calendar date written `YYYY-MM-DD`, as in a request or in a config file.
 */
final class Date
{
    /**
     * The date at midnight UTC, or null for any other value, such as `2027-02-30`, `2027-2-3` or `tomorrow`.
     */
    public static function parse(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) ? self::fromText($value) : null;
    }

    private static function fromText(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
