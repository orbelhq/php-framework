<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Bookshop\Orders\Domain\Order;
use Bookshop\Orders\Domain\OrderId;
use Bookshop\Orders\Domain\OrderRepository;
use Override;

final readonly class CallingOrders implements OrderRepository
{
    #[Override]
    public function get(OrderId $id): Order
    {
        new ForgivingPaymentGateway()->pay('Emma');

        return Order::place($id, 'ann', 'Emma');
    }

    #[Override]
    public function save(Order $order): void {}

    #[Override]
    public function remove(Order $order): void {}
}
