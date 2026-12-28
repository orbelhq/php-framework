<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives\Parcels;

use Orbel\Kernel\Primitives\Decimal;

final readonly class Weight extends Decimal
{
    public const int PLACES = 3;
}
