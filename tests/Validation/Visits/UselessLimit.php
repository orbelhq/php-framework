<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Validation\Between;

final readonly class UselessLimit
{
    public function __construct(#[Between(1, 5)] string $name)
    {
        VisitWrong::when($name === '');
    }
}
