<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain;

use Orbel\Domain\ValueObject;
use Witness\Parcels\Domain\Errors\TrackingNumberInvalid;

final readonly class TrackingNumber extends ValueObject
{
    public function __construct(public string $value)
    {
        TrackingNumberInvalid::when(preg_match('/\A[A-Z0-9]{10}\z/', $value) !== 1);
    }
}
