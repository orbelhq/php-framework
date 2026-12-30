<?php

declare(strict_types=1);

namespace Orbel\Decimal;

/** @internal */
trait Comparison
{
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
}
