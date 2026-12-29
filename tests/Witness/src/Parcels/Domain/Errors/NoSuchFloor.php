<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class NoSuchFloor extends Invalid
{
    #[Override]
    protected $message = 'A floor is between -5 and 200.';
}
