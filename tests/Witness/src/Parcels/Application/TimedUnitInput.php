<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

use Orbel\Validation\Between;

final class TimedUnitInput
{
    #[Between(0, 20)]
    public int $secondsBefore = 0;

    #[Between(0, 20)]
    public int $secondsInside = 0;

    #[Between(0, 20)]
    public int $secondsReading = 0;

    public ?string $next = null;

    public ?string $url = null;
}
