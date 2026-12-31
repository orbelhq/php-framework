<?php

declare(strict_types=1);

namespace Florist\Orders\Application;

use Florist\Orders\Domain\OrderId;
use Florist\Orders\Domain\OrderRepository;
use Orbel\Application\Caller;

final readonly class ShipOrder
{
    public function __construct(private OrderRepository $orders) {}

    public function run(Caller $caller, OrderId $orderId): void
    {
        $order = $this->orders->get($orderId);
        $order->ship();
        $this->orders->save($order);
    }
}
