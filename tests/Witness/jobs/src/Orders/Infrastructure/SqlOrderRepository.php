<?php

declare(strict_types=1);

namespace Printshop\Orders\Infrastructure;

use Orbel\Persistence\Database;
use Override;
use Printshop\Orders\Domain\Order;
use Printshop\Orders\Domain\OrderId;
use Printshop\Orders\Domain\OrderRepository;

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
