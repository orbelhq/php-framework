<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\CustomerId;
use App\Orders\Domain\OrderId;
use App\Orders\Domain\OrderRepository;
use Orbel\Application\Caller;

final readonly class CancelOrder
{
    public function __construct(private OrderRepository $orders) {}

    public function run(Caller $caller, OrderId $orderId): OrderView
    {
        $order = $this->orders->get($orderId, new CustomerId($caller->id));
        $order->cancel();
        $this->orders->save($order);

        return OrderView::of($order);
    }
}
