<?php

declare(strict_types=1);

namespace Bookshop\Orders\Application;

use Bookshop\Orders\Domain\OrderId;
use Orbel\Application\Caller;
use Orbel\Domain\ListOf;

interface OrderQueries
{
    public function getOrder(Caller $caller, OrderId $orderId): OrderView;

    /** @return list<OrderId> */
    #[ListOf(OrderId::class)]
    public function listOrdersToArchive(Caller $caller): array;
}
