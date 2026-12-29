<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

enum VisitKind: string
{
    case Rent = 'rent';
    case Sale = 'sale';
}
