<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain;

use DateTimeImmutable;
use Orbel\Domain\ValueObject;

final readonly class Sending extends ValueObject
{
    public function __construct(
        public TrackingNumber $trackingNumber,
        public string $sender,
        public DateTimeImmutable $registeredAt,
    ) {}
}
