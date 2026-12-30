<?php

declare(strict_types=1);

namespace Energy\Meters\Application;

use Energy\Meters\Domain\MeterState;
use Orbel\Application\Caller;

interface MeterQueries
{
    public function mainState(Caller $caller): MeterState;
}
