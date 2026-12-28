<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Domain\Parcels;

use Orbel\Kernel\Domain\Error\Invalid;
use Orbel\Kernel\Domain\ValueObject;
use Orbel\Kernel\Number\Number;

final readonly class ShippingWeight extends ValueObject
{
    public function __construct(public Number $kilograms)
    {
        Invalid::when($kilograms->isNegative(), 'weight_negative', 'A weight is 0 or more.');
    }
}
