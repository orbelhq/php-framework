<?php

declare(strict_types=1);

namespace Witness\Measurements\Application;

use Orbel\Application\View;
use Orbel\Decimal\Decimal;
use Witness\Measurements\Domain\MeasurementId;

final readonly class MeasurementView extends View
{
    public function __construct(public MeasurementId $id, public Decimal $kilograms) {}
}
