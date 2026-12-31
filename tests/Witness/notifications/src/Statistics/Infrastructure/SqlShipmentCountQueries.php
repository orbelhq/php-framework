<?php

declare(strict_types=1);

namespace Florist\Statistics\Infrastructure;

use Florist\Statistics\Application\ShipmentCountQueries;
use Florist\Statistics\Application\ShipmentCountView;
use Florist\Statistics\Domain\ShipmentCountId;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlShipmentCountQueries implements ShipmentCountQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getCount(Caller $caller, ShipmentCountId $orderId): ShipmentCountView
    {
        $counts = $this->reads->list(ShipmentCountView::class, 'FROM shipment_counts WHERE id = ?', $orderId);

        return $counts[0] ?? new ShipmentCountView(0);
    }
}
