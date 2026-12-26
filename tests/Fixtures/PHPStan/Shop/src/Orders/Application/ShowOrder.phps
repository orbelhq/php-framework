<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\Order;
use App\Orders\Domain\Orders;
use App\Orders\OrderExport;

final readonly class ShowOrder
{
    public function __construct(private Orders $orders, private FindsOrders $finds) {}

    public function __invoke(int $id): Order
    {
        return $this->orders->find($id + $this->finds->count());
    }

    public function orders(): Orders
    {
        return $this->orders;
    }

    public function exported(OrderExport $export): void {} // want: App\Orders\OrderExport leads to the tables
}
