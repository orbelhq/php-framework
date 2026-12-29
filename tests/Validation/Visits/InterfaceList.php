<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Countable;
use Orbel\Domain\ListOf;

final readonly class InterfaceList
{
    /** @param list<Countable> $names */
    public function __construct(#[ListOf(Countable::class)] array $names)
    {
        VisitWrong::when($names === []);
    }
}
