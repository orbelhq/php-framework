<?php

declare(strict_types=1);

namespace Orbel\Decimal;

use BcMath\Number as Exact;
use LogicException;
use RoundingMode;

/** @internal */
trait Splitting
{
    /**
     * What a division leaves goes to the first parts, one smallest unit each: their sum is the number itself.
     *
     * @param list<int> $weights `[1, 1, 1]` for three equal parts, `[70, 30]` for two unequal ones
     * @return list<self>
     */
    public function split(array $weights, int $places): array
    {
        $total = array_reduce($weights, static fn(Exact $sum, int $weight): Exact => $sum->add($weight), new Exact(0));

        if ($total->compare(0) <= 0 || array_any($weights, static fn(int $weight): bool => $weight < 0)) {
            throw new LogicException('A weight is 0 or more, and one of them is above 0.');
        }

        if (!$this->rounded($places, RoundingMode::TowardsZero)->equals($this)) {
            throw new LogicException("{$this->value} has more than {$places} decimals. Round it before it is split.");
        }

        $parts = array_map(fn(int $weight): self => $this->part($weight, $total, $places), $weights);

        return $this->completed($parts, $weights, $places);
    }

    private function part(int $weight, Exact $total, int $places): self
    {
        return self::of($this->exact->mul($weight)->div($total, $places));
    }

    /**
     * @param list<self> $parts
     * @param list<int> $weights
     * @return list<self>
     */
    private function completed(array $parts, array $weights, int $places): array
    {
        $subtract = static fn(Exact $left, self $part): Exact => $left->sub($part->exact);
        $left = array_reduce($parts, $subtract, $this->exact);
        $smallest = self::of(self::smallest($places));
        $unit = $this->isNegative() ? $smallest->negated() : $smallest;

        foreach ($parts as $position => $part) {
            if ($left->compare(0) === 0 || ($weights[$position] ?? 0) === 0) {
                continue;
            }

            $parts[$position] = $part->plus($unit);
            $left = $left->sub($unit->exact);
        }

        return $parts;
    }
}
