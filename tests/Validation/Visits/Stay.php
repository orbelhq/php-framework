<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Visits;

use DateTimeImmutable;
use Orbel\Domain\ValueObject;

final readonly class Stay extends ValueObject
{
    public function __construct(public DateTimeImmutable $startsAt, public int $nights = 1) {}
}
