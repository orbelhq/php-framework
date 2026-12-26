<?php

declare(strict_types=1);

namespace App\Orders;

use App\Sales\Infrastructure\SqlSales;
use Orbel\Data\Tables;
use Orbel\Http\Created;

final readonly class OrderJobs
{
    public function __construct(private OrderService $orders, private Tables $tables) {}

    public function send(CreateParams $params, Order $order, OrderResponse $response, Created $created): void {}

    public function sale(SqlSales $sales): void {}
}
