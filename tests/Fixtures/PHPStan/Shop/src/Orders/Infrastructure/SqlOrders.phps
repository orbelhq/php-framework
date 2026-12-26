<?php

declare(strict_types=1);

namespace App\Orders\Infrastructure;

use App\Orders\Application\FindsOrders;
use App\Orders\Domain\AbstractOrder;
use App\Orders\Domain\Order;
use App\Orders\Domain\Orders;
use Orbel\Data\Tables;

final readonly class SqlOrders extends AbstractOrder implements FindsOrders, Orders
{
    public function __construct(private Tables $tables) {}

    public static function on(Tables $tables): self
    {
        return new self($tables);
    }

    public static function hidden(Tables $tables): object
    {
        return new self($tables);
    }

    public static function total(): int
    {
        return 1;
    }

    public function find(int $id): Order
    {
        return new Order($this->tables->database->lastId());
    }

    public function count(): int
    {
        return 1;
    }
}
