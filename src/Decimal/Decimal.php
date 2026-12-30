<?php

declare(strict_types=1);

namespace Orbel\Decimal;

use BcMath\Number as Exact;
use TypeError;

/** An exact number: a float would lose digits. */
final readonly class Decimal
{
    use Arithmetic;
    use Comparison;
    use Rounding;
    use Sign;
    use Splitting;

    /** Without a limit, one very long number received by the API would keep the processor busy. */
    private const int DIGITS = 100;

    public string $value;

    private Exact $exact;

    /** @param int|string $value written here, because PHP would cut the decimals of a float to make a native int */
    public function __construct(mixed $value)
    {
        $value = self::text($value);

        if (!is_numeric($value) || preg_match('/\A(-?)(0|[1-9]\d*)(?:\.(\d+))?\z/', $value, $part) !== 1) {
            throw new InvalidDecimal();
        }

        $decimals = rtrim($part[3] ?? '', '0');

        if (strlen($part[2] . $decimals) > self::DIGITS) {
            throw new InvalidDecimal('A number has at most ' . self::DIGITS . ' digits.');
        }

        $digits = $decimals === '' ? $part[2] : "{$part[2]}.{$decimals}";
        $this->value = $digits === '0' ? $digits : $part[1] . $digits;
        $this->exact = new Exact($value);
    }

    private static function text(mixed $value): string
    {
        if (!is_int($value) && !is_string($value)) {
            throw new TypeError('A number is an int or a text, such as "0.3". A float has already lost digits.');
        }

        return (string) $value;
    }

    private static function of(Exact $result): self
    {
        return new self($result->value);
    }
}
