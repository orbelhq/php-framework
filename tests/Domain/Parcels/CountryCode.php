<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Domain\Parcels;

use Orbel\Kernel\Domain\ValueObject;

final readonly class CountryCode extends ValueObject
{
    public function __construct(public string $value)
    {
        CountryCodeInvalid::when(preg_match('/\A[A-Z]{2}\z/', $value) !== 1);
    }
}
