<?php

declare(strict_types=1);

namespace Witness\Measurements\Infrastructure;

use Orbel\Persistence\Database;
use Override;
use Witness\Measurements\Domain\Measurement;
use Witness\Measurements\Domain\MeasurementRepository;

final readonly class SqlMeasurementRepository implements MeasurementRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function save(Measurement $measurement): void
    {
        $this->database->save('measurements', $measurement);
    }
}
