<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

final readonly class Circular
{
    public function __construct(?self $next = null)
    {
        VisitWrong::when($next === null);
    }
}
