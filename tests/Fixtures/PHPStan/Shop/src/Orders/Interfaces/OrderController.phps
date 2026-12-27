<?php

declare(strict_types=1);

namespace App\Orders\Interfaces;

use App\Orders\Application\FindsOrders;
use App\Orders\Application\ShowOrder;
use App\Orders\Domain\Order;
use App\Orders\Domain\Orders;
use App\Orders\Domain\Payments;
use App\Orders\Infrastructure\SqlOrders;

final readonly class OrderController
{
    public function __construct(
        private Orders $orders, // want: App\Orders\Domain\Orders is a port on the tables
        private Payments $payments,
        private FindsOrders $finds,
    ) {}

    public function show(int $id, ShowOrder $show): Order
    {
        return $show->orders()->find($id); // want: App\Orders\Domain\Orders is a port on the tables
    }

    public function named(SqlOrders $orders): void {}
}
