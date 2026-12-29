<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\Caller;
use Orbel\Application\UnitOfWork;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelRepository;

final readonly class StoreInUnit
{
    public function __construct(private ParcelRepository $parcels, private UnitOfWork $work) {}

    public function run(Caller $caller, ParcelId $parcelId, UnitInput $input): void
    {
        match ($input->units) {
            'one' => $this->work->run(fn() => $this->close($parcelId)),
            'nested' => $this->work->run(function () use ($parcelId): void {
                $this->close($parcelId);
                $this->work->run(static fn() => null);
            }),
            default => $this->close($parcelId),
        };
    }

    private function close(ParcelId $id): void
    {
        $parcel = $this->parcels->get($id);
        $parcel->close();
        $this->parcels->save($parcel);
    }
}
