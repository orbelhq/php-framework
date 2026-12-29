<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\Caller;
use Witness\Parcels\Domain\Handling;
use Witness\Parcels\Domain\Parcel;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelRepository;
use Witness\Parcels\Domain\Sending;

final readonly class RegisterParcel
{
    public function __construct(private ParcelRepository $parcels) {}

    public function run(Caller $caller, RegisterParcelInput $input): ParcelView
    {
        $parcel = new Parcel(
            ParcelId::new(),
            new Sending($input->trackingNumber, $input->sender, $caller->now),
            $input->label,
            new Handling($input->priority),
            $input->insurance,
            $input->floor,
            $input->lines,
        );
        $this->parcels->save($parcel);

        return ShownParcel::of($parcel);
    }
}
