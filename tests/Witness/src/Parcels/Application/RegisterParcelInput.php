<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Domain\ListOf;
use Orbel\Validation\Between;
use Orbel\Validation\Length;
use Witness\Parcels\Domain\Floor;
use Witness\Parcels\Domain\Money;
use Witness\Parcels\Domain\ParcelLine;
use Witness\Parcels\Domain\TrackingNumber;

final class RegisterParcelInput
{
    public TrackingNumber $trackingNumber;
    #[Length(1, 40)]
    public string $sender;
    #[Length(1, 200)]
    public string $label;
    #[Between(0, 1000)]
    public int $priority = 0;
    public ?Money $insurance = null;
    public ?Floor $floor = null;
    /** @var list<ParcelLine> */
    #[ListOf(ParcelLine::class)]
    public array $lines = [];
}
