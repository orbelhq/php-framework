<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

final readonly class ListPeriodsInput
{
    public function __construct(?Period $period = null)
    {
        VisitWrong::when($period?->firstHour === 0);
    }
}
