<?php

declare(strict_types=1);

namespace Witness\Visits\Domain;

enum VisitLength: int
{
    case HalfAnHour = 30;
    case OneHour = 60;
    case OneHourAndAHalf = 90;
}
