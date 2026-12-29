<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Validation\Between;

final class WeighParcelInput
{
    #[Between(1, 100000)]
    public int $grams;
    #[Between(0, 20)]
    public int $seconds = 0;
}
