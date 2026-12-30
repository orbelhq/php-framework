<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\Caller;
use SplQueue;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelRepository;

final readonly class ExhaustMemory
{
    public function __construct(private ParcelRepository $parcels) {}

    public function run(Caller $caller, ParcelId $parcelId): void
    {
        $parcel = $this->parcels->get($parcelId);
        $parcel->close();
        $this->parcels->save($parcel);
        $kept = new SplQueue();

        while ($kept->count() < PHP_INT_MAX) {
            $kept->enqueue(new SplQueue());
        }
    }
}
