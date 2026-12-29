<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class ParcelAlreadyClosed extends Conflict
{
    #[Override]
    protected $message = 'The parcel is already closed.';
}
