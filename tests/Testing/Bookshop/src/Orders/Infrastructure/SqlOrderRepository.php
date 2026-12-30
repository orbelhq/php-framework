<?php

declare(strict_types=1);

namespace Bookshop\Orders\Infrastructure;

use Bookshop\Orders\Domain\Order;
use Bookshop\Orders\Domain\OrderId;
use Bookshop\Orders\Domain\OrderRepository;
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

    #[Override]
    public function remove(Order $order): void
    {
        $this->database->remove('orders', $order);
    }
}
