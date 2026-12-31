<?php

declare(strict_types=1);

namespace Florist\Statistics\Application;

use Florist\Statistics\Domain\ShipmentCountId;
use Orbel\Application\Caller;

interface ShipmentCountQueries
{
    public function getCount(Caller $caller, ShipmentCountId $orderId): ShipmentCountView;
}
