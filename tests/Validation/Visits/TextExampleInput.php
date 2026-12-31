<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Validation\Example;

final readonly class TextExampleInput
{
    public function __construct(#[Example('5')] int $floor)
    {
        VisitWrong::when($floor < 0);
    }
}
