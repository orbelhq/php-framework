<?php

declare(strict_types=1);

namespace Witness\Measurements\Application;

use Orbel\Application\Caller;
use Witness\Measurements\Domain\Measurement;
use Witness\Measurements\Domain\MeasurementId;
use Witness\Measurements\Domain\MeasurementRepository;

final readonly class Measure
{
    public function __construct(private MeasurementRepository $measurements) {}

    public function run(Caller $caller, MeasureInput $input): MeasurementView
    {
        $measurement = Measurement::of(MeasurementId::new(), $input->kilograms);
        $this->measurements->save($measurement);

        return MeasurementView::of($measurement);
    }
}
