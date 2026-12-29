<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Domain\ValueObject;
use Orbel\Number\Number;
use RoundingMode;

final readonly class Discount extends ValueObject
{
    public Number $rate;

    public function __construct(public string $text)
    {
        $this->rate = new Number($text)->dividedBy(new Number(100), 4, RoundingMode::HalfEven);
    }
}
