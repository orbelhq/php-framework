<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives\Parcels;

use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Primitives\Number;
use Orbel\Kernel\Primitives\ValueObject;

final readonly class ShippingWeight extends ValueObject
{
    public function __construct(public Number $kilograms)
    {
        Invalid::when($kilograms->isNegative(), 'weight_negative', 'A weight is 0 or more.');
    }
}
