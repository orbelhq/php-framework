<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use DateTimeImmutable;
use Orbel\Application\View;
use Orbel\Domain\ListOf;
use Witness\Parcels\Domain\Floor;
use Witness\Parcels\Domain\Money;
use Witness\Parcels\Domain\ParcelId;
use Witness\Parcels\Domain\ParcelLine;
use Witness\Parcels\Domain\ParcelStatus;
use Witness\Parcels\Domain\TrackingNumber;

final readonly class ParcelView extends View
{
    /** @param list<ParcelLine> $lines */
    public function __construct(
        public ParcelId $id,
        public TrackingNumber $trackingNumber,
        public string $sender,
        public string $label,
        public int $priority,
        public int $grams,
        public ParcelStatus $status,
        public ?Money $insurance,
        public ?Floor $floor,
        #[ListOf(ParcelLine::class)]
        public array $lines,
        public DateTimeImmutable $registeredAt,
        public int $version,
    ) {}
}
