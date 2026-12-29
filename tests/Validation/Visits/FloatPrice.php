<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

final readonly class FloatPrice
{
    public function __construct(float $price)
    {
        VisitWrong::when($price < 0.0);
    }
}
