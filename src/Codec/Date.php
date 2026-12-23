<?php

declare(strict_types=1);

namespace Orbel\Codec;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A calendar date written `YYYY-MM-DD`, as in a request, and a moment as an HTTP header writes it.
 */
final class Date
{
    private const string HTTP = 'D, d M Y H:i:s \G\M\T';

    /**
     * The date at midnight UTC, or null for any other value, such as `2027-02-30`, `2027-2-3` or `tomorrow`.
     */
    public static function parse(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) ? self::fromText($value) : null;
    }

    /**
     * The moment in a header such as `Sunset` (RFC 9110 §5.6.7): `Thu, 01 Jul 2027 00:00:00 GMT`.
     */
    public static function http(DateTimeImmutable $moment): string
    {
        return $moment->setTimezone(new DateTimeZone('UTC'))->format(self::HTTP);
    }

    private static function fromText(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
