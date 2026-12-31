<?php

declare(strict_types=1);

namespace Market\Orders\Application;

use Market\Orders\Domain\Order;
use Market\Orders\Domain\OrderId;
use Market\Orders\Domain\OrderRepository;
use Orbel\Application\Caller;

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
