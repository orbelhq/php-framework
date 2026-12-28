<?php

declare(strict_types=1);

namespace Orbel\Kernel\Number;

use BcMath\Number as Exact;
use LogicException;
use Orbel\Kernel\Domain\Error\Invalid;
use RoundingMode;

final readonly class Number
{
    /** Without a limit, one very long number received by the API would keep the processor busy. */
    private const int DIGITS = 100;

    /** The digits of the exact result, before it is rounded. */
    private const int LONGEST_POWER = 20_000;

    private const string CODE = 'invalid_number';

    public string $value;

    private Exact $exact;

    public function __construct(int|string $value)
    {
        $value = (string) $value;

        if (!is_numeric($value) || preg_match('/\A(-?)(0|[1-9]\d*)(?:\.(\d+))?\z/', $value, $part) !== 1) {
            throw new Invalid(self::CODE, 'A number is written as 12 or 1.5, with a point before its decimals.');
        }

        $decimals = rtrim($part[3] ?? '', '0');
        Invalid::when(strlen($part[2] . $decimals) > self::DIGITS, self::CODE, 'A number has at most ' . self::DIGITS . ' digits.');

        $digits = $decimals === '' ? $part[2] : "{$part[2]}.{$decimals}";
        $this->value = $digits === '0' ? $digits : $part[1] . $digits;
        $this->exact = new Exact($value);
    }

    /** @param list<self> $numbers */
    public static function sum(array $numbers): self
    {
        return array_reduce($numbers, static fn(self $sum, self $one): self => $sum->plus($one), new self(0));
    }

    public function plus(self $other): self
    {
        return self::of($this->exact->add($other->exact));
    }

    public function minus(self $other): self
    {
        return self::of($this->exact->sub($other->exact));
    }

    public function times(self $other): self
    {
        return self::of($this->exact->mul($other->exact));
    }

    public function dividedBy(self $divisor, int $places, RoundingMode $rounding): self
    {
        $quotient = $this->exact->div($divisor->exact, $places + 1);
        $rest = $this->exact->sub($quotient->mul($divisor->exact));

        // The digits that were cut off still decide: 2.5001 goes up even when 2.5 does not.
        $sign = $this->isNegative() === $divisor->isNegative() ? 1 : -1;
        $cut = new Exact($sign)->div(new Exact(10)->pow($places + 2), $places + 2);

        return self::of(($rest->compare(0) === 0 ? $quotient : $quotient->add($cut))->round($places, $rounding));
    }

    public function remainder(self $divisor): self
    {
        return self::of($this->exact->mod($divisor->exact));
    }

    public function power(int $exponent, int $places, RoundingMode $rounding): self
    {
        if ($exponent < 0) {
            throw new LogicException('A power is 0 or more. Divide 1 by the positive power.');
        }

        Invalid::when(strlen($this->value) * $exponent > self::LONGEST_POWER, self::CODE, 'This power is too large to be calculated.');

        return self::of($this->exact->pow($exponent)->round($places, $rounding));
    }

    public function negated(): self
    {
        return self::of($this->exact->mul(-1));
    }

    public function absolute(): self
    {
        return $this->isNegative() ? $this->negated() : $this;
    }

    public function rounded(int $places, RoundingMode $rounding): self
    {
        return self::of($this->exact->round($places, $rounding));
    }

    /** @return int below 0, 0 or above 0, as `usort` expects */
    public function compareTo(self $other): int
    {
        return $this->exact->compare($other->exact);
    }

    public function isLessThan(self $other): bool
    {
        return $this->compareTo($other) < 0;
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->compareTo($other) > 0;
    }

    public function isNegative(): bool
    {
        return str_starts_with($this->value, '-');
    }

    public function isZero(): bool
    {
        return $this->value === '0';
    }

    public function isWhole(): bool
    {
        return !str_contains($this->value, '.');
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    private static function of(Exact $result): self
    {
        return new self($result->value);
    }
}
