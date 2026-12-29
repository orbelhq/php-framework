<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class SenderAlreadyWaits extends Conflict
{
    #[Override]
    protected $message = 'This sender already has an open parcel.';
}
