<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\OrderId;
use Orbel\Application\Caller;
use Orbel\Application\Page;
use Orbel\Domain\ListOf;

interface OrderQueries
{
    public function getOrder(Caller $caller, OrderId $orderId): OrderView;

    /** @return Page<OrderView> */
    #[ListOf(OrderView::class)]
    public function listOrders(Caller $caller, ListOrdersInput $input): Page;
}
