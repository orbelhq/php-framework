<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives\Parcels;

use Orbel\Kernel\Primitives\Decimal;

final readonly class ExchangeRate extends Decimal
{
    public const int PLACES = 6;
}
