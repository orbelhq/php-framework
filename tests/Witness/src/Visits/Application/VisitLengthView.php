<?php

declare(strict_types=1);

namespace Witness\Visits\Application;

use Orbel\Application\View;
use Witness\Visits\Domain\VisitLength;

final readonly class VisitLengthView extends View
{
    public function __construct(public VisitLength $minutes) {}
}
