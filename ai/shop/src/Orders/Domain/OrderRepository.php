<?php

declare(strict_types=1);

namespace App\Orders\Domain;

interface OrderRepository
{
    public function get(OrderId $id, CustomerId $customerId): Order;

    public function getAny(OrderId $id): Order;

    public function save(Order $order): void;
}
