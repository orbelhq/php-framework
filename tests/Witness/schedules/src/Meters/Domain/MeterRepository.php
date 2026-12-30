<?php

declare(strict_types=1);

namespace Energy\Meters\Domain;

interface MeterRepository
{
    public function getMain(): Meter;

    public function save(Meter $meter): void;
}
