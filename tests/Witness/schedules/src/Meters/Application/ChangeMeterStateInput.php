<?php

declare(strict_types=1);

namespace Energy\Meters\Application;

use Energy\Meters\Domain\MeterState;

final class ChangeMeterStateInput
{
    public readonly MeterState $state;
}
