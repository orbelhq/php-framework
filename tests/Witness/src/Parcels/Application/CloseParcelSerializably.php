<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\Caller;
use Witness\Parcels\Domain\Errors\LastOpenParcel;
use Witness\Parcels\Domain\ParcelCounts;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelRepository;

final readonly class CloseParcelSerializably
{
    public function __construct(private ParcelRepository $parcels, private ParcelCounts $counts) {}

    public function run(Caller $caller, ParcelId $parcelId, WaitInput $input): void
    {
        $parcel = $this->parcels->get($parcelId);
        LastOpenParcel::when($this->counts->open($parcel->sending->sender) < 2);
        sleep($input->seconds);
        $parcel->close();
        $this->parcels->save($parcel);
    }
}
