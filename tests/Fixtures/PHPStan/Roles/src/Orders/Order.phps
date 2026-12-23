<?php

declare(strict_types=1);

namespace App\Orders;

use Orbel\Data\Model;
use PDO;

#[Model]
final readonly class Order
{
    public int $id;

    public OrderStatus $status;

    public function paid(OrderService $service, PDO $pdo): void {}
}
