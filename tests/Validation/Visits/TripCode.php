<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use Orbel\Domain\ValueObject;
use Orbel\Validation\Example;

final readonly class TripCode extends ValueObject
{
    public function __construct(#[Example('TRIP-7')] public string $value) {}
}
