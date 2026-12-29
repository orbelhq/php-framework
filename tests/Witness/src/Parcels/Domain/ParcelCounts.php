<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain;

interface ParcelCounts
{
    public function open(string $sender): int;
}
