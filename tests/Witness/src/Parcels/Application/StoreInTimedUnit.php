<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\Caller;
use Orbel\Application\UnitOfWork;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelRepository;

final readonly class StoreInTimedUnit
{
    public function __construct(
        private ParcelRepository $parcels,
        private UnitOfWork $work,
        private Carrier $carrier,
        private ParcelQueries $queries,
    ) {}

    public function run(Caller $caller, ParcelId $parcelId, TimedUnitInput $input): ParcelView
    {
        sleep($input->secondsBefore);
        $this->work->run(fn() => $this->close($parcelId, $input->secondsInside));
        $this->queries->readDuring($input->secondsReading);

        match ($input->next) {
            'unit' => $this->work->run(fn() => $this->weigh($parcelId)),
            'call' => $this->carrier->announce($input->url ?? ''),
            default => null,
        };

        return $this->queries->getParcel($caller, $parcelId);
    }

    private function close(ParcelId $id, int $seconds): void
    {
        $parcel = $this->parcels->get($id);
        sleep($seconds);
        $parcel->close();
        $this->parcels->save($parcel);
    }

    private function weigh(ParcelId $id): void
    {
        $parcel = $this->parcels->get($id);
        $parcel->weigh(1);
        $this->parcels->save($parcel);
    }
}
