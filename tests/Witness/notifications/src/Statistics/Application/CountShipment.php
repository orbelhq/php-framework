<?php

declare(strict_types=1);

namespace Florist\Statistics\Application;

use Florist\Statistics\Domain\ShipmentCountId;
use Florist\Statistics\Domain\ShipmentCountRepository;
use Orbel\Application\Caller;

final readonly class CountShipment
{
    public function __construct(private ShipmentCountRepository $counts) {}

    public function run(Caller $caller, ShipmentCountId $orderId): void
    {
        $count = $this->counts->getOrStart($orderId);
        $count->add();
        $this->counts->save($count);
    }
}
