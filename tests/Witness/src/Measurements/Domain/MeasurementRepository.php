<?php

declare(strict_types=1);

namespace Witness\Measurements\Domain;

interface MeasurementRepository
{
    public function save(Measurement $measurement): void;
}
