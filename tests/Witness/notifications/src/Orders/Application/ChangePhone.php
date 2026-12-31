<?php

declare(strict_types=1);

namespace Florist\Orders\Application;

use Florist\Orders\Domain\OrderId;
use Florist\Orders\Domain\OrderRepository;
use Orbel\Application\Caller;

final readonly class ChangePhone
{
    public function __construct(private OrderRepository $orders) {}

    public function run(Caller $caller, OrderId $orderId, PhoneInput $input): void
    {
        $order = $this->orders->get($orderId);
        $order->changePhone($input->phone);
        $this->orders->save($order);
    }
}
