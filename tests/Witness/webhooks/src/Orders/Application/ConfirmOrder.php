<?php

declare(strict_types=1);

namespace Market\Orders\Application;

use Market\Orders\Domain\OrderId;
use Market\Orders\Domain\OrderRepository;
use Orbel\Application\Caller;

final readonly class ConfirmOrder
{
    public function __construct(private OrderRepository $orders) {}

    public function run(Caller $caller, OrderId $orderId): void
    {
        $order = $this->orders->get($orderId);
        $order->confirm();
        $this->orders->save($order);
    }
}
