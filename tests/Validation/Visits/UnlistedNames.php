<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

final readonly class UnlistedNames
{
    /** @param list<string> $names */
    public function __construct(array $names)
    {
        VisitWrong::when($names === []);
    }
}
