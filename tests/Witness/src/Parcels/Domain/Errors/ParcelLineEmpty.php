<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class ParcelLineEmpty extends Invalid
{
    #[Override]
    protected $message = 'A line has one item at least.';
}
