<?php

declare(strict_types=1);

namespace App\Orders\Domain;

interface Orders
{
    public function find(int $id): Order;
}
