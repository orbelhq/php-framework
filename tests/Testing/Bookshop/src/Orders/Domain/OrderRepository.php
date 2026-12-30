<?php

declare(strict_types=1);

namespace Bookshop\Orders\Domain;

interface OrderRepository
{
    public function get(OrderId $id): Order;

    public function save(Order $order): void;

    public function remove(Order $order): void;
}
