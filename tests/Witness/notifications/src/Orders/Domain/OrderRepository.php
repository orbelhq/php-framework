<?php

declare(strict_types=1);

namespace Florist\Orders\Domain;

interface OrderRepository
{
    public function get(OrderId $id): Order;

    public function save(Order $order): void;
}
