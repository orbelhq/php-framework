<?php

declare(strict_types=1);

namespace Bookshop\Orders\Application;

use Bookshop\Orders\Domain\OrderId;
use Bookshop\Orders\Domain\OrderRepository;
use Orbel\Application\Caller;

final readonly class RenameOrder
{
    public function __construct(private OrderRepository $orders) {}

    public function run(Caller $caller, OrderId $orderId, RenameOrderInput $input): OrderView
    {
        $order = $this->orders->get($orderId);
        $order->rename($input->title);
        $this->orders->save($order);

        return OrderView::of($order);
    }
}
