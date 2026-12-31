<?php

declare(strict_types=1);

namespace Market\Orders\Application;

use Market\Orders\Domain\OrderId;
use Orbel\Application\View;
use Orbel\Decimal\Decimal;

final readonly class OrderView extends View
{
    public function __construct(
        public OrderId $id,
        public int $paid,
        public string $method,
        public Decimal $tip,
    ) {}
}
