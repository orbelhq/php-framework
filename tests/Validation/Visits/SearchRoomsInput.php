<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Validation\Example;

final readonly class SearchRoomsInput
{
    public function __construct(#[Example(5)] public int $floor = 1) {}
}
