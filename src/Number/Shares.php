<?php

declare(strict_types=1);

namespace Orbel\Number;

use LogicException;
use RoundingMode;

final readonly class Shares
{
    private int $total;

    /** @param list<int> $weights `[1, 1, 1]` for three equal shares, `[70, 30]` for two unequal ones */
    public function __construct(private array $weights)
    {
        $this->total = array_sum($weights);

        if ($this->total < 1 || array_any($weights, static fn(int $weight): bool => $weight < 0)) {
            throw new LogicException('A weight is 0 or more, and one of them is above 0.');
        }
    }

    /**
     * What a division leaves goes to the first shares, one smallest unit each: their sum is the number itself.
     *
     * @return list<Number>
     */
    public function of(Number $whole, int $places): array
    {
        if (!$whole->rounded($places, RoundingMode::TowardsZero)->equals($whole)) {
            throw new LogicException("{$whole->value} has more than {$places} decimals. Round it before it is shared.");
        }

        $shares = array_map(fn(int $weight): Number => $this->share($whole, $weight, $places), $this->weights);
        $left = $whole->minus(Number::sum($shares));
        $unit = new Number($places === 0 ? '1' : '0.' . str_repeat('0', $places - 1) . '1');

        return $this->completed($shares, $left, $whole->isNegative() ? $unit->negated() : $unit);
    }

    private function share(Number $whole, int $weight, int $places): Number
    {
        $weighted = $whole->times(new Number($weight));

        return $weighted->dividedBy(new Number($this->total), $places, RoundingMode::TowardsZero);
    }

    /**
     * @param list<Number> $shares
     * @return list<Number>
     */
    private function completed(array $shares, Number $left, Number $unit): array
    {
        foreach ($shares as $place => $share) {
            if ($left->isZero() || ($this->weights[$place] ?? 0) === 0) {
                continue;
            }

            $shares[$place] = $share->plus($unit);
            $left = $left->minus($unit);
        }

        return $shares;
    }
}
