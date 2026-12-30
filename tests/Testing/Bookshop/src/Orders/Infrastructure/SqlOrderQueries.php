<?php

declare(strict_types=1);

namespace Bookshop\Orders\Infrastructure;

use Bookshop\Orders\Application\OrderQueries;
use Bookshop\Orders\Application\OrderView;
use Bookshop\Orders\Domain\OrderId;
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

    #[Override]
    public function listOrdersToArchive(Caller $caller): array
    {
        return $this->reads->ids(OrderId::class, 'FROM orders WHERE is_archived = FALSE');
    }
}
