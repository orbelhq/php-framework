<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives\Parcels;

use Orbel\Kernel\Primitives\Decimal;

final readonly class TooPreciseNumber extends Decimal
{
    public const int PLACES = 7;
}
