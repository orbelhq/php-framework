<?php

declare(strict_types=1);

namespace Orbel\Data;

use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Orbel\Codec\Json;

/**
 * The values of a row as its columns hold them.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final class Values
{
    /**
     * The values as their columns hold them, by field.
     *
     * @param iterable<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    public static function of(iterable $values): array
    {
        return array_map(self::column(...), iterator_to_array($values));
    }

    /**
     * A date is stored in UTC, an enum by its value, and a list or an object as JSON.
     */
    private static function column(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => self::utc($value),
            is_array($value), is_object($value) => Json::encode($value),
            default => $value,
        };
    }

    private static function utc(DateTimeInterface $date): string
    {
        return DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');
    }
}
