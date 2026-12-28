<?php

declare(strict_types=1);

namespace Orbel\Kernel\Primitives;

use RoundingMode;

/**
 * The result of a division of positive integers, rounded without a `float`.
 *
 * @internal
 */
final readonly class Quotient
{
    public function __construct(private int $whole, private int $remainder, private int $divisor) {}

    public function rounded(RoundingMode $rounding): int
    {
        return $this->goesUp($rounding) ? $this->whole + 1 : $this->whole;
    }

    private function goesUp(RoundingMode $rounding): bool
    {
        $side = 2 * $this->remainder <=> $this->divisor;

        return match ($rounding) {
            RoundingMode::AwayFromZero, RoundingMode::PositiveInfinity => $this->remainder > 0,
            RoundingMode::TowardsZero, RoundingMode::NegativeInfinity => false,
            RoundingMode::HalfAwayFromZero => $side >= 0,
            RoundingMode::HalfTowardsZero => $side > 0,
            RoundingMode::HalfEven => $side > 0 || ($side === 0 && $this->whole % 2 === 1),
            RoundingMode::HalfOdd => $side > 0 || ($side === 0 && $this->whole % 2 === 0),
        };
    }
}
