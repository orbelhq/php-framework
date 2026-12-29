<?php

declare(strict_types=1);

namespace Orbel\Tests\Domain\Parcels;

use Orbel\Domain\ValueObject;

final readonly class Destination extends ValueObject
{
    public function __construct(public CountryCode $country, public string $city) {}
}
