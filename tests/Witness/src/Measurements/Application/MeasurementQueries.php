<?php

declare(strict_types=1);

namespace Witness\Measurements\Application;

use Orbel\Application\Caller;
use Witness\Measurements\Domain\MeasurementId;

interface MeasurementQueries
{
    public function getMeasurement(Caller $caller, MeasurementId $measurementId): MeasurementView;
}
