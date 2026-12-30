<?php

declare(strict_types=1);

namespace Orbel\Decimal;

/** @internal */
trait Sign
{
    public function isNegative(): bool
    {
        return str_starts_with($this->value, '-');
    }

    public function negated(): self
    {
        return self::of($this->exact->mul(-1));
    }

    public function absolute(): self
    {
        return $this->isNegative() ? $this->negated() : $this;
    }
}
