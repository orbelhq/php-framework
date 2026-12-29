<?php

declare(strict_types=1);

namespace Orbel\Number;

use RoundingMode;

/** @internal */
trait Rounding
{
    public function rounded(int $places, RoundingMode $rounding): self
    {
        return self::of($this->exact->round($places, $rounding));
    }
}
