<?php

declare(strict_types=1);

namespace Printshop\Orders\Domain\Events;

use Printshop\Orders\Domain\OrderId;

final readonly class OrderNoteAdded
{
    /** @param int $position 1 for the first note of the order */
    public function __construct(public OrderId $orderId, public string $text, public int $position) {}
}
