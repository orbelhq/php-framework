<?php

declare(strict_types=1);

namespace App\Orders\Infrastructure;

use App\Orders\Domain\CustomerId;
use App\Orders\Domain\Order;
use App\Orders\Domain\OrderId;
use App\Orders\Domain\OrderRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlOrderRepository implements OrderRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function get(OrderId $id, CustomerId $customerId): Order
    {
        return $this->database->get(Order::class, 'FROM orders WHERE id = ? AND customer_id = ?', $id, $customerId);
    }

    #[Override]
    public function getAny(OrderId $id): Order
    {
        return $this->database->get(Order::class, 'FROM orders WHERE id = ?', $id);
    }

    #[Override]
    public function save(Order $order): void
    {
        $this->database->save('orders', $order);
    }
}
