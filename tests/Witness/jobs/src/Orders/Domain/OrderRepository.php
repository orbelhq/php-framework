<?php

declare(strict_types=1);

namespace Printshop\Orders\Domain;

interface OrderRepository
{
    public function get(OrderId $id): Order;

    public function save(Order $order): void;
}
