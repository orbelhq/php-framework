<?php

declare(strict_types=1);

namespace Orbel\Kernel\Primitives;

use LogicException;
use RoundingMode;

/** An exact number with a point. Its class says how many digits follow the point, from 1 to 6. */
abstract readonly class Decimal
{
    public const int PLACES = 0;

    /** A number of 18 digits always fits in an integer, which the three databases sort and add without a loss. */
    private const int DIGITS = 18;

    private const string CODE = 'invalid_number';

    private const string TOO_LARGE = 'This number is too large.';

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

    final public function plus(self $other): static
    {
        return new static(self::write($this->units + $this->unitsOf($other)));
    }

    final public function minus(self $other): static
    {
        return new static(self::write($this->units - $this->unitsOf($other)));
    }

    final public function isLessThan(self $other): bool
    {
        return $this->units < $this->unitsOf($other);
    }

    /** The result keeps the digits of this number, so the project says how to round the others. */
    final public function times(self $factor, RoundingMode $rounding): static
    {
        // Each number is cut in two, because the whole product can be larger than an integer.
        $scale = $factor::scale();
        $whole = intdiv($this->units, $scale);
        $rest = $this->units % $scale;
        $most = $whole === 0 ? PHP_INT_MAX : intdiv(10 ** self::DIGITS, abs($whole));
        Invalid::when(abs($factor->units) > $most, self::CODE, self::TOO_LARGE);

        $small = $rest * ($factor->units % $scale);
        $large = $whole * $factor->units + $rest * intdiv($factor->units, $scale) + intdiv($small, $scale);

        return new static(self::write(new Quotient($large, $small % $scale, $scale)->rounded($rounding)));
    }

    /** A weight and a rate have different units: adding or comparing them has no meaning. */
    private function unitsOf(self $other): int
    {
        return $other instanceof static ? $other->units : throw new LogicException(static::class . ' and ' . $other::class . ' are different numbers.');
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
        Invalid::when(strlen($whole) + static::PLACES > self::DIGITS, self::CODE, self::TOO_LARGE);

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
