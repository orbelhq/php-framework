<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client\Parcels;

final readonly class ParcelResponse
{
    public function __construct(
        public string $trackingNumber,
        public ?Stop $lastStop = null,
        public string $hasAPhone = '',
    ) {}
}
