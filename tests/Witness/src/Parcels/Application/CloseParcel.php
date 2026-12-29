<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\Caller;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelRepository;

final readonly class CloseParcel
{
    public function __construct(private ParcelRepository $parcels) {}

    public function run(Caller $caller, ParcelId $parcelId): ParcelView
    {
        $parcel = $this->parcels->get($parcelId);
        $parcel->close();
        $this->parcels->save($parcel);

        return ShownParcel::of($parcel);
    }
}
