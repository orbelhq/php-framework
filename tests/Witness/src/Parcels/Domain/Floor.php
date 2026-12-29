<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain;

use Orbel\Domain\ValueObject;
use Witness\Parcels\Domain\Errors\NoSuchFloor;

final readonly class Floor extends ValueObject
{
    public function __construct(public int $value)
    {
        NoSuchFloor::when($value < -5 || $value > 200);
    }
}
