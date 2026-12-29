<?php

declare(strict_types=1);

namespace Orbel\Number;

use BcMath\Number as Exact;

final readonly class Number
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

    public function __construct(int|string $value)
    {
        $value = (string) $value;

        if (!is_numeric($value) || preg_match('/\A(-?)(0|[1-9]\d*)(?:\.(\d+))?\z/', $value, $part) !== 1) {
            throw new InvalidNumber();
        }

        $decimals = rtrim($part[3] ?? '', '0');

        if (strlen($part[2] . $decimals) > self::DIGITS) {
            throw new InvalidNumber('A number has at most ' . self::DIGITS . ' digits.');
        }

        $digits = $decimals === '' ? $part[2] : "{$part[2]}.{$decimals}";
        $this->value = $digits === '0' ? $digits : $part[1] . $digits;
        $this->exact = new Exact($value);
    }

    private static function of(Exact $result): self
    {
        return new self($result->value);
    }
}
