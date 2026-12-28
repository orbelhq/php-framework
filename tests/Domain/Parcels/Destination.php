<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Domain\Parcels;

use Orbel\Kernel\Domain\ValueObject;

final readonly class Destination extends ValueObject
{
    public function __construct(public CountryCode $country, public string $city) {}
}
