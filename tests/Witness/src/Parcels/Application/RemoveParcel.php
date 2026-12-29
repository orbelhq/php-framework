<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\Caller;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelRepository;

final readonly class RemoveParcel
{
    public function __construct(private ParcelRepository $parcels) {}

    public function run(Caller $caller, ParcelId $parcelId): void
    {
        $this->parcels->remove($this->parcels->get($parcelId));
    }
}
