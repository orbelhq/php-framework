<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\Caller;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelRepository;

final readonly class PairParcels
{
    public function __construct(private ParcelRepository $parcels) {}

    public function run(Caller $caller, ParcelId $parcelId, PairParcelsInput $input): void
    {
        foreach ([$parcelId, $input->otherParcelId] as $id) {
            $parcel = $this->parcels->get($id);
            $parcel->weigh(1);
            $this->parcels->save($parcel);
        }
    }
}
