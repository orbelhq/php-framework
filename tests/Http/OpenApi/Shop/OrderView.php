<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi\Shop;

use DateTimeImmutable;
use Orbel\Application\View;
use Orbel\Decimal\Decimal;
use Orbel\Domain\ListOf;
use Witness\Parcels\Domain\ParcelId;
use Witness\Visits\Domain\PhoneNumber;

final readonly class OrderView extends View
{
    /** @param list<OrderView> $parts */
    public function __construct(
        public ParcelId $id,
        public bool $isPaid,
        public int $quantity,
        public ?string $note,
        public Decimal $weight,
        public DateTimeImmutable $placedAt,
        public PhoneNumber $phone,
        public OrderStatus $status,
        public Priority $priority,
        #[ListOf(OrderView::class)]
        public array $parts,
    ) {}
}
