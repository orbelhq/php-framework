<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Validation\Between;

final class WaitInput
{
    #[Between(0, 20)]
    public int $seconds = 0;
}
