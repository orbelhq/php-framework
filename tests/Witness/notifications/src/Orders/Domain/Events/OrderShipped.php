<?php

declare(strict_types=1);

namespace Florist\Orders\Domain\Events;

use Florist\Orders\Domain\OrderId;

final readonly class OrderShipped
{
    public function __construct(public OrderId $orderId) {}
}
