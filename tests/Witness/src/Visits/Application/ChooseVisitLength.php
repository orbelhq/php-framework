<?php

declare(strict_types=1);

namespace Witness\Visits\Application;

use Orbel\Application\Caller;

final readonly class ChooseVisitLength
{
    public function run(Caller $caller, VisitLengthInput $input): VisitLengthView
    {
        return new VisitLengthView($input->minutes);
    }
}
