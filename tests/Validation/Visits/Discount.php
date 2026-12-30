<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Decimal\Decimal;
use Orbel\Domain\ValueObject;
use RoundingMode;

final readonly class Discount extends ValueObject
{
    public Decimal $rate;

    public function __construct(public string $text)
    {
        $this->rate = new Decimal($text)->dividedBy(new Decimal(100), 4, RoundingMode::HalfEven);
    }
}
