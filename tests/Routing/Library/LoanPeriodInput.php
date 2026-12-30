<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

final readonly class LoanPeriodInput
{
    public function __construct(public int $startsAt, public int $endsAt)
    {
        WrongPeriod::when($this->endsAt <= $this->startsAt);
    }
}
