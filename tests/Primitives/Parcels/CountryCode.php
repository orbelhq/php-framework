<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives\Parcels;

use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Primitives\ValueObject;

final readonly class CountryCode extends ValueObject
{
    public function __construct(public string $value)
    {
        Invalid::when(preg_match('/\A[A-Z]{2}\z/', $value) !== 1, 'country_code_invalid', 'A country code has two capital letters.');
    }
}
