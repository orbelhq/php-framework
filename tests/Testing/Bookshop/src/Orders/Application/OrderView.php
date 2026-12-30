<?php

declare(strict_types=1);

namespace Bookshop\Orders\Application;

use Bookshop\Orders\Domain\OrderId;
use Orbel\Application\View;

final readonly class OrderView extends View
{
    public function __construct(
        public OrderId $id,
        public string $buyerId,
        public string $title,
        public int $receiptCount,
        public bool $isArchived,
        public int $version,
    ) {}
}
