<?php

declare(strict_types=1);

namespace Florist\Orders\Infrastructure;

use Florist\Orders\Domain\Order;
use Florist\Orders\Domain\OrderId;
use Florist\Orders\Domain\OrderRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlOrderRepository implements OrderRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function get(OrderId $id): Order
    {
        return $this->database->get(Order::class, 'FROM orders WHERE id = ?', $id);
    }

    #[Override]
    public function save(Order $order): void
    {
        $this->database->save('orders', $order);
    }
}
