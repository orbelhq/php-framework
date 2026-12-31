<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

final readonly class Luggage
{
    public function __construct(public int $bags = 1) {}
}
