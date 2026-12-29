<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class TrackingNumberInvalid extends Invalid
{
    #[Override]
    protected $message = 'A tracking number has 10 capital letters or digits.';
}
