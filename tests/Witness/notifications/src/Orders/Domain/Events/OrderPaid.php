<?php

declare(strict_types=1);

namespace Florist\Orders\Domain\Events;

use Florist\Orders\Domain\OrderId;

final readonly class OrderPaid
{
    public function __construct(public OrderId $orderId) {}
}
