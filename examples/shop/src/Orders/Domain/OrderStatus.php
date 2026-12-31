<?php

declare(strict_types=1);

namespace App\Orders\Domain;

enum OrderStatus: string
{
    case Placed = 'placed';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
}
