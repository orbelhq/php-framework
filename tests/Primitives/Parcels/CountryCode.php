<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives\Parcels;

use Orbel\Kernel\Primitives\Invalid;
use Orbel\Kernel\Primitives\Text;
use Override;

final readonly class CountryCode extends Text
{
    #[Override]
    protected static function check(string $value): void
    {
        Invalid::when(preg_match('/\A[A-Z]{2}\z/', $value) !== 1, 'country_code_invalid', 'A country code has two capital letters.');
    }
}
