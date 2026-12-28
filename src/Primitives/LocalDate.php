<?php

declare(strict_types=1);

namespace Orbel\Kernel\Primitives;

use DateTimeImmutable;
use DateTimeZone;
use Override;

/** A day without an hour, such as a birthday. */
final readonly class LocalDate extends Text
{
    public const string EXAMPLE = '2027-01-05';

    public static function of(DateTimeImmutable $time, string $zone): self
    {
        return new self($time->setTimezone(new DateTimeZone($zone))->format('Y-m-d'));
    }

    #[Override]
    protected static function check(string $value): void
    {
        // MySQL keeps no day before the year 1000.
        $isDay = preg_match('/\A([1-9]\d{3})-(\d{2})-(\d{2})\z/', $value, $part) === 1
            && checkdate((int) $part[2], (int) $part[3], (int) $part[1]);

        Invalid::when(!$isDay, 'invalid_date', 'A day is written as ' . self::EXAMPLE . '.');
    }
}
