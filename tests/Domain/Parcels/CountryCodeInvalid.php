<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Domain\Parcels;

use Orbel\Kernel\Domain\Error\Invalid;
use Override;

final class CountryCodeInvalid extends Invalid
{
    #[Override]
    protected $message = 'A country code has two capital letters.';
}
