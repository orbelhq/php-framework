<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Validation\Example;
use Orbel\Validation\Length;

final readonly class WrongExampleInput
{
    public function __construct(#[Example('REF')] #[Length(5, 5)] string $code)
    {
        VisitWrong::when($code === '');
    }
}
