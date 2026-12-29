<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

final class ListVisitsInput
{
    public VisitFloor $floor = VisitFloor::Ground;

    public int $size = 1;

    public bool $isUrgent = false;
}
