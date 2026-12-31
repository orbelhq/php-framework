<?php

declare(strict_types=1);

namespace Printshop\Orders\Application;

use Orbel\Application\Caller;
use Printshop\Orders\Domain\Order;
use Printshop\Orders\Domain\OrderId;
use Printshop\Orders\Domain\OrderRepository;

final readonly class PlaceOrder
{
    public function __construct(private OrderRepository $orders) {}

    public function run(Caller $caller): OrderView
    {
        $order = Order::place(OrderId::new());
        $this->orders->save($order);

        return OrderView::of($order);
    }
}
