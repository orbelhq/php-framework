<?php

declare(strict_types=1);

namespace Orbel\Tests\Domain\Parcels;

use Orbel\Domain\ValueObject;
use Orbel\Number\Number;

final readonly class ShippingWeight extends ValueObject
{
    public function __construct(public Number $kilograms)
    {
        WeightNegative::when($kilograms->isNegative());
    }
}
