<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Decimal\Decimal;
use Orbel\Domain\ValueObject;

final readonly class Weight extends ValueObject
{
    public function __construct(public Decimal $kilograms) {}
}
