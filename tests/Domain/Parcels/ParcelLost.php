<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Domain\Parcels;

use Orbel\Kernel\Domain\Error\Conflict;
use Override;

final class ParcelLost extends Conflict
{
    #[Override]
    protected $message = 'The parcel is lost.';
}
