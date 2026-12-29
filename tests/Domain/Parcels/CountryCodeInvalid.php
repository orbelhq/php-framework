<?php

declare(strict_types=1);

namespace Orbel\Tests\Domain\Parcels;

use Orbel\Domain\Error\Invalid;
use Override;

final class CountryCodeInvalid extends Invalid
{
    #[Override]
    protected $message = 'A country code has two capital letters.';
}
