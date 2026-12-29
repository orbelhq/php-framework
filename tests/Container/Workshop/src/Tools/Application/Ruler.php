<?php

declare(strict_types=1);

namespace Workshop\Tools\Application;

use DateTimeZone;

final class Ruler
{
    public string $unit {
        get => $this->zone->getName();
    }

    private readonly DateTimeZone $zone;

    public function __construct()
    {
        $this->zone = new DateTimeZone('UTC');
    }
}
