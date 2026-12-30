<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\Caller;
use Orbel\Application\UnitOfWork;
use Witness\Parcels\Domain\ParcelId;

final readonly class CallCarrier
{
    public function __construct(private Carrier $carrier, private UnitOfWork $work) {}

    public function run(Caller $caller, ParcelId $parcelId, CarrierCallInput $input): void
    {
        $input->inUnit
            ? $this->work->run(fn() => $this->carrier->announce($input->url))
            : $this->carrier->announce($input->url);
    }
}
