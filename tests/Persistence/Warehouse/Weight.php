<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Domain\ValueObject;
use Orbel\Number\Number;

final readonly class Weight extends ValueObject
{
    public function __construct(public Number $kilograms) {}
}
