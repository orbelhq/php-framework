<?php

declare(strict_types=1);

namespace Bookshop\Orders\Domain\Events;

use Bookshop\Orders\Domain\OrderId;

final readonly class OrderCopied
{
    public function __construct(public OrderId $orderId, public int $copiesLeft) {}
}
