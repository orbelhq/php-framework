<?php

declare(strict_types=1);

namespace Witness\Parcels\Application;

interface Carrier
{
    public function announce(string $url): void;
}
