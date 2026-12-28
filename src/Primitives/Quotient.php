<?php

declare(strict_types=1);

namespace Orbel\Kernel\Primitives;

use RoundingMode;

/**
 * The result of a division of integers, rounded without a `float`. The remainder has the sign of the result.
 *
 * @internal
 */
final readonly class Quotient
{
    public function __construct(private int $whole, private int $remainder, private int $divisor) {}

    public function rounded(RoundingMode $rounding): int
    {
        return $this->goesAwayFromZero($rounding) ? $this->whole + ($this->remainder <=> 0) : $this->whole;
    }

    private function goesAwayFromZero(RoundingMode $rounding): bool
    {
        $side = 2 * abs($this->remainder) <=> $this->divisor;
        // 1 when the whole is odd, so that a tie, whose side is 0, goes to the even or to the odd neighbor.
        $parity = abs($this->whole % 2);

        return match ($rounding) {
            RoundingMode::AwayFromZero => $this->remainder !== 0,
            RoundingMode::TowardsZero => false,
            RoundingMode::PositiveInfinity => $this->remainder > 0,
            RoundingMode::NegativeInfinity => $this->remainder < 0,
            RoundingMode::HalfAwayFromZero => $side >= 0,
            RoundingMode::HalfTowardsZero => $side > 0,
            RoundingMode::HalfEven => $side + $parity > 0,
            RoundingMode::HalfOdd => $side >= $parity,
        };
    }
}
