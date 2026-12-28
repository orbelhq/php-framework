<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives\Parcels;

use Orbel\Kernel\Primitives\Decimal;
use Orbel\Kernel\Primitives\Invalid;
use Override;

final readonly class ShippingWeight extends Decimal
{
    public const int PLACES = 3;

    #[Override]
    protected function check(): void
    {
        Invalid::when($this->units < 0, 'weight_negative', 'A weight is 0 or more.');
    }
}
