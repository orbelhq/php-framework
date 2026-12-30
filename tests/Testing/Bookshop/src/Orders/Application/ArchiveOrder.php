<?php

declare(strict_types=1);

namespace Bookshop\Orders\Application;

use Bookshop\Orders\Domain\OrderId;
use Bookshop\Orders\Domain\OrderRepository;
use Orbel\Application\Caller;

final readonly class ArchiveOrder
{
    public function __construct(private OrderRepository $orders) {}

    public function run(Caller $caller, OrderId $orderId): void
    {
        $order = $this->orders->get($orderId);
        $order->archive();
        $this->orders->save($order);
    }
}
