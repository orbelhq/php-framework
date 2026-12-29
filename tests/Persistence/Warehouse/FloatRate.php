<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Application\View;

final readonly class FloatRate extends View
{
    public function __construct(public float $rate) {}
}
