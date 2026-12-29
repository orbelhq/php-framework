<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use DateTime;

final readonly class InternalClass
{
    public function __construct(DateTime $startsAt)
    {
        VisitWrong::when($startsAt->getOffset() !== 0);
    }
}
