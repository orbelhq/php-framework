<?php

declare(strict_types=1);

namespace Orbel\Tests\Domain\Parcels;

use Orbel\Domain\ValueObject;

final readonly class CountryCode extends ValueObject
{
    public function __construct(public string $value)
    {
        CountryCodeInvalid::when(preg_match('/\A[A-Z]{2}\z/', $value) !== 1);
    }
}
