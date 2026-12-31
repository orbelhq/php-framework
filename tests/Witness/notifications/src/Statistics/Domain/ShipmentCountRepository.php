<?php

declare(strict_types=1);

namespace Florist\Statistics\Domain;

interface ShipmentCountRepository
{
    public function getOrStart(ShipmentCountId $id): ShipmentCount;

    public function save(ShipmentCount $shipmentCount): void;
}
