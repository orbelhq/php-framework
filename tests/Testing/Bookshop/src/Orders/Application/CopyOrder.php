<?php

declare(strict_types=1);

namespace Bookshop\Orders\Application;

use Bookshop\Orders\Domain\OrderId;
use Bookshop\Orders\Domain\OrderRepository;
use Orbel\Application\Caller;

final readonly class CopyOrder
{
    public function __construct(private OrderRepository $orders) {}

    public function run(Caller $caller, OrderId $orderId, int $copiesLeft): void
    {
        $order = $this->orders->get($orderId);
        $order->copy($copiesLeft);
        $this->orders->save($order);
    }
}
