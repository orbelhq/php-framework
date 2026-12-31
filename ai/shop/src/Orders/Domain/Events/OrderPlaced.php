<?php

declare(strict_types=1);

namespace App\Orders\Domain\Events;

use App\Orders\Domain\OrderId;

final readonly class OrderPlaced
{
    public function __construct(public OrderId $orderId) {}
}
