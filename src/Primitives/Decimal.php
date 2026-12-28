<?php

declare(strict_types=1);

namespace Orbel\Kernel\Primitives;

use LogicException;

/** An exact number with a point. Its class says how many digits follow the point, from 1 to 6. */
abstract readonly class Decimal
{
    public const int PLACES = 0;

    /** A number of 18 digits always fits in an integer, which the three databases sort and add without a loss. */
    private const int DIGITS = 18;

    private const string CODE = 'invalid_number';

    public string $value;

    /** The number without its point: 1.250 has 1250 units. */
    public int $units;

    final public function __construct(string $value)
    {
        if (static::PLACES < 1 || static::PLACES > 6) {
            throw new LogicException(static::class . '::PLACES is between 1 and 6.');
        }

        $this->units = self::read($value);
        $this->value = self::write($this->units);
    }

    /** How many units make one. */
    private static function scale(): int
    {
        return (int) 10 ** static::PLACES;
    }

    private static function read(string $value): int
    {
        $matches = preg_match('/\A(-?)(0|[1-9]\d*)(?:\.(\d+))?\z/', $value, $part);
        Invalid::when($matches !== 1, self::CODE, self::advice());

        $whole = $part[2];
        $decimals = $part[3] ?? '';
        Invalid::when(strlen($decimals) > static::PLACES, self::CODE, self::advice());
        Invalid::when(strlen($whole) + static::PLACES > self::DIGITS, self::CODE, 'This number is too large.');

        $units = (int) $whole * self::scale() + (int) str_pad($decimals, static::PLACES, '0');

        return $part[1] === '-' ? -$units : $units;
    }

    private static function write(int $units): string
    {
        $sign = $units < 0 ? '-' : '';
        $decimals = str_pad((string) (abs($units) % self::scale()), static::PLACES, '0', STR_PAD_LEFT);

        return $sign . intdiv(abs($units), self::scale()) . '.' . $decimals;
    }

    private static function advice(): string
    {
        return sprintf(
            'A number is written as 1.%s, with at most %d digits after the point.',
            str_pad('5', static::PLACES, '0'),
            static::PLACES,
        );
    }
}
