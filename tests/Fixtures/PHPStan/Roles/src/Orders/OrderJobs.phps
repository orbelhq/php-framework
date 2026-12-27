<?php

declare(strict_types=1);

namespace App\Orders;

use App\Sales\Infrastructure\SqlSales;
use Orbel\Doctrine\Entities;
use Orbel\Http\Created;

final readonly class OrderJobs
{
    public function __construct(private OrderService $orders, private Entities $entities) {}

    public function send(CreateParams $params, Order $order, OrderResponse $response, Created $created): void {}

    public function sale(SqlSales $sales): void {}
}
