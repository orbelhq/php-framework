<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\Caller;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelRepository;

final readonly class WeighParcel
{
    public function __construct(private ParcelRepository $parcels) {}

    public function run(Caller $caller, ParcelId $parcelId, WeighParcelInput $input): ParcelView
    {
        $parcel = $this->parcels->get($parcelId);
        sleep($input->seconds);
        $parcel->weigh($input->grams);
        $this->parcels->save($parcel);

        return ShownParcel::of($parcel);
    }
}
