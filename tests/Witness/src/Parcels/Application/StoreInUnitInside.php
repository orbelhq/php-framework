<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\Caller;
use Orbel\Application\UnitOfWork;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelRepository;

final readonly class StoreInUnitInside
{
    public function __construct(private ParcelRepository $parcels, private UnitOfWork $work) {}

    public function run(Caller $caller, ParcelId $parcelId): void
    {
        $this->work->run(function () use ($parcelId): void {
            $parcel = $this->parcels->get($parcelId);
            $parcel->close();
            $this->parcels->save($parcel);
        });
    }
}
