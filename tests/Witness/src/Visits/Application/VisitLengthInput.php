<?php

declare(strict_types=1);

namespace Witness\Visits\Application;

use Witness\Visits\Domain\VisitLength;

final class VisitLengthInput
{
    public VisitLength $minutes;
}
