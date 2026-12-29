<?php

declare(strict_types=1);

namespace Orbel\Tests\Domain\Parcels;

use Orbel\Domain\Error\Missing;
use Override;

final class ParcelNotFound extends Missing
{
    #[Override]
    protected $message = 'This parcel does not exist.';
}
