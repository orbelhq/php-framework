<?php

declare(strict_types=1);

namespace Witness\Measurements\Domain;

use Orbel\Decimal\Decimal;
use Orbel\Domain\AggregateRoot;

final class Measurement extends AggregateRoot
{
    private function __construct(public readonly MeasurementId $id, public readonly Decimal $kilograms) {}

    public static function of(MeasurementId $id, Decimal $kilograms): self
    {
        return new self($id, $kilograms);
    }
}
