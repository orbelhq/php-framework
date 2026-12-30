<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Application\Caller;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelRepository;

final readonly class CallCarrierInside
{
    public function __construct(private ParcelRepository $parcels, private Carrier $carrier) {}

    public function run(Caller $caller, ParcelId $parcelId, CarrierUrlInput $input): void
    {
        $this->parcels->get($parcelId);
        $this->carrier->announce($input->url);
    }
}
