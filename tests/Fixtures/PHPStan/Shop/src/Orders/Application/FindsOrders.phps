<?php

declare(strict_types=1);

namespace App\Orders\Application;

interface FindsOrders
{
    public function count(): int;
}
