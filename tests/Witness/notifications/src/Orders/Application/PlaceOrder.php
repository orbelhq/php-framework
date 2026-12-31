<?php

declare(strict_types=1);

namespace Florist\Orders\Application;

use Florist\Orders\Domain\Order;
use Florist\Orders\Domain\OrderId;
use Florist\Orders\Domain\OrderRepository;
use Orbel\Application\Caller;

final readonly class PlaceOrder
{
    public function __construct(private OrderRepository $orders) {}

    public function run(Caller $caller, PhoneInput $input): OrderView
    {
        $order = Order::place(OrderId::new(), $input->phone);
        $this->orders->save($order);

        return OrderView::of($order);
    }
}
