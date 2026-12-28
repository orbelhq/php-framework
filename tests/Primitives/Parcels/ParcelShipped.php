<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives\Parcels;

final readonly class ParcelShipped
{
    public function __construct(public ParcelId $parcelId) {}
}
