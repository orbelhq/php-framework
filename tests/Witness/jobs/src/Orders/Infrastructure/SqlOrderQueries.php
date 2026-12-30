<?php

declare(strict_types=1);

namespace Printshop\Orders\Infrastructure;

use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;
use Printshop\Orders\Application\OrderQueries;
use Printshop\Orders\Application\OrderView;
use Printshop\Orders\Domain\OrderId;

final readonly class SqlOrderQueries implements OrderQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getOrder(Caller $caller, OrderId $orderId): OrderView
    {
        return $this->reads->get(OrderView::class, 'FROM orders WHERE id = ?', $orderId);
    }
}
