<?php

declare(strict_types=1);

namespace Market\Orders\Infrastructure;

use Market\Orders\Application\OrderQueries;
use Market\Orders\Application\OrderView;
use Market\Orders\Domain\OrderId;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlOrderQueries implements OrderQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getOrder(Caller $caller, OrderId $orderId): OrderView
    {
        return $this->reads->get(OrderView::class, 'FROM orders WHERE id = ?', $orderId);
    }
}
