<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

final readonly class Period
{
    public function __construct(public int $firstHour, public int $lastHour)
    {
        PeriodEmpty::when($lastHour <= $firstHour);
    }
}
