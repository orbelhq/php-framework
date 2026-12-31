<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use DateTimeImmutable;
use Orbel\Decimal\Decimal;

final readonly class TripInput
{
    public function __construct(
        public int $nights = 1,
        public Luggage $luggage = new Luggage(),
        public DateTimeImmutable $leavesAt = new DateTimeImmutable(),
        public Decimal $price = new Decimal('9.50'),
        public Seats $seats = new Seats(2),
        public VisitKind $kind = VisitKind::Sale,
        public ?TripCode $code = null,
    ) {}
}
