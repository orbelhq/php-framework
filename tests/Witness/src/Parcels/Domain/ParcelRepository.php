<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain;

interface ParcelRepository
{
    public function get(ParcelId $id): Parcel;

    public function save(Parcel $parcel): void;

    public function remove(Parcel $parcel): void;
}
