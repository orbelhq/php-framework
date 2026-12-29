<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class ParcelAlreadyRegistered extends Conflict
{
    #[Override]
    protected $message = 'Another parcel has this tracking number.';
}
