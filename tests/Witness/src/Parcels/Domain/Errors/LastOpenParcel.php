<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class LastOpenParcel extends Conflict
{
    #[Override]
    protected $message = 'This is the last open parcel.';
}
