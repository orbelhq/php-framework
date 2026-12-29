<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Witness\Parcels\Domain\ParcelId;

final class PairParcelsInput
{
    public ParcelId $otherParcelId;
}
