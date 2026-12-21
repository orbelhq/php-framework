<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use Orbel\Data\Model;

#[Model]
final readonly class Sensor
{
    public string $kind;
}
