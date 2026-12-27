<?php

declare(strict_types=1);

namespace App\Orders\Infrastructure;

use App\Orders\Application\FindsOrders;
use App\Orders\Domain\AbstractOrder;
use App\Orders\Domain\Order;
use App\Orders\Domain\Orders;
use Orbel\Database\Database;

final readonly class SqlOrders extends AbstractOrder implements FindsOrders, Orders
{
    public function __construct(private Database $database, public int $limit = 50) {}

    public static function on(Database $database): self
    {
        return new self($database);
    }

    public static function hidden(Database $database): object
    {
        return new self($database);
    }

    public static function total(): int
    {
        return 1;
    }

    public function find(int $id): Order
    {
        return new Order($this->database->lastId());
    }

    public function count(): int
    {
        return 1;
    }
}
