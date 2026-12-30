<?php

declare(strict_types=1);

namespace Orbel\Tests\Domain\Parcels;

use Orbel\Decimal\Decimal;
use Orbel\Domain\ValueObject;

final readonly class ShippingWeight extends ValueObject
{
    public function __construct(public Decimal $kilograms)
    {
        WeightNegative::when($kilograms->isNegative());
    }
}
