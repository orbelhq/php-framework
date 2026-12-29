<?php

declare(strict_types=1);

namespace Orbel\Tests\Domain\Parcels;

use Orbel\Domain\Error\Conflict;
use Override;

final class ParcelLost extends Conflict
{
    #[Override]
    protected $message = 'The parcel is lost.';
}
