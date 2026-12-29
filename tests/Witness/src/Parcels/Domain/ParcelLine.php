<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain;

use Orbel\Domain\ValueObject;
use Witness\Parcels\Domain\Errors\ParcelLineEmpty;

final readonly class ParcelLine extends ValueObject
{
    public function __construct(public string $item, public int $quantity)
    {
        ParcelLineEmpty::when($quantity < 1);
    }
}
