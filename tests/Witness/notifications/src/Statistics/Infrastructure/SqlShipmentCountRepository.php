<?php

declare(strict_types=1);

namespace Florist\Statistics\Infrastructure;

use Florist\Statistics\Domain\ShipmentCount;
use Florist\Statistics\Domain\ShipmentCountId;
use Florist\Statistics\Domain\ShipmentCountRepository;
use Orbel\Persistence\Database;
use Orbel\Persistence\NotFound;
use Override;

final readonly class SqlShipmentCountRepository implements ShipmentCountRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function getOrStart(ShipmentCountId $id): ShipmentCount
    {
        try {
            return $this->database->get(ShipmentCount::class, 'FROM shipment_counts WHERE id = ?', $id);
        } catch (NotFound) {
            return ShipmentCount::start($id);
        }
    }

    #[Override]
    public function save(ShipmentCount $shipmentCount): void
    {
        $this->database->save('shipment_counts', $shipmentCount);
    }
}
