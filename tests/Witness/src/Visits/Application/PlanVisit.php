<?php

declare(strict_types=1);

namespace Witness\Visits\Application;

use Orbel\Application\Caller;
use Witness\Visits\Domain\VisitId;

final readonly class PlanVisit
{
    public function run(Caller $caller, PlanVisitInput $input): VisitView
    {
        return new VisitView(
            VisitId::new(),
            $input->startsAt,
            $input->phones,
            $input->email,
            $input->reminderOn,
            $input->note,
            $input->guests,
        );
    }
}
