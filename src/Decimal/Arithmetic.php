<?php

declare(strict_types=1);

namespace Orbel\Decimal;

use BcMath\Number as Exact;
use LogicException;
use RoundingMode;

/** @internal */
trait Arithmetic
{
    /** The digits of the exact result, before it is rounded. */
    private const int MAX_POWER_DIGITS = 20_000;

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
        self::checkPlaces($places);
        $quotient = $this->exact->div($divisor->exact, $places + 1);
        $isExact = $quotient->mul($divisor->exact)->compare($this->exact) === 0;
        $complete = $isExact ? $quotient : $quotient->add($this->trace($divisor, $places + 2));

        return self::of($complete->round($places, $rounding));
    }

    /** It has the sign of the number: what remains of -7 divided by 3 is -1. */
    public function remainder(self $divisor): self
    {
        return self::of($this->exact->mod($divisor->exact));
    }

    public function power(int $exponent, int $places, RoundingMode $rounding): self
    {
        self::checkPlaces($places);

        if ($exponent < 0) {
            throw new LogicException('A power is 0 or more. Divide 1 by the positive power.');
        }

        if (strlen($this->value) * $exponent > self::MAX_POWER_DIGITS) {
            throw new InvalidDecimal('This power is too large to be calculated.');
        }

        return self::of($this->exact->pow($exponent)->round($places, $rounding));
    }

    /** The digits that were cut off still decide: 2.5001 goes up even when 2.5 does not. */
    private function trace(self $divisor, int $places): Exact
    {
        $trace = self::smallest($places);

        return $this->isNegative() === $divisor->isNegative() ? $trace : $trace->mul(-1);
    }

    /** @return Exact such as 0.01 for 2 places */
    private static function smallest(int $places): Exact
    {
        return new Exact(10)->pow(-$places, $places);
    }
}
