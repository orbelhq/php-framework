<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Domain\ValueObject;

final readonly class Seats extends ValueObject
{
    public function __construct(public int $value)
    {
        SeatsOdd::when($value % 2 !== 0);
    }
}
