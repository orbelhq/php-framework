<?php

declare(strict_types=1);

namespace App\Orders\Application;

use App\Orders\Domain\CustomerId;
use App\Orders\Domain\Money;
use App\Orders\Domain\OrderId;
use App\Orders\Domain\OrderLine;
use App\Orders\Domain\OrderStatus;
use DateTimeImmutable;
use Orbel\Application\View;
use Orbel\Domain\ListOf;

final readonly class OrderView extends View
{
    /** @param list<OrderLine> $lines */
    public function __construct(
        public OrderId $id,
        public CustomerId $customerId,
        public OrderStatus $status,
        #[ListOf(OrderLine::class)]
        public array $lines,
        public Money $total,
        public DateTimeImmutable $placedAt,
    ) {}
}
