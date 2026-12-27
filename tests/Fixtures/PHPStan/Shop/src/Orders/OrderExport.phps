<?php

declare(strict_types=1);

namespace App\Orders;

use App\Orders\Infrastructure\SqlOrders;

final readonly class OrderExport
{
    public function __construct(private SqlOrders $orders) {}
}
