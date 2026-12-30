<?php

declare(strict_types=1);

namespace Witness\Measurements\Infrastructure;

use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;
use Witness\Measurements\Application\MeasurementQueries;
use Witness\Measurements\Application\MeasurementView;
use Witness\Measurements\Domain\MeasurementId;

final readonly class SqlMeasurementQueries implements MeasurementQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getMeasurement(Caller $caller, MeasurementId $measurementId): MeasurementView
    {
        return $this->reads->get(MeasurementView::class, 'FROM measurements WHERE id = ?', $measurementId);
    }
}
