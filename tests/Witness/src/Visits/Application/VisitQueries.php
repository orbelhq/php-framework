<?php

declare(strict_types=1);

namespace Witness\Visits\Application;

use Orbel\Application\Caller;

final readonly class VisitQueries
{
    public function getLength(Caller $caller, VisitLengthInput $input): VisitLengthView
    {
        return new VisitLengthView($input->minutes);
    }
}
