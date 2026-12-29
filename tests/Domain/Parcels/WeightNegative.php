<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Domain\Parcels;

use Orbel\Kernel\Domain\Error\Invalid;
use Override;

final class WeightNegative extends Invalid
{
    #[Override]
    protected $message = 'A weight is 0 or more.';
}
