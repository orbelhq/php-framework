<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Application\View;

final readonly class Slot extends View
{
    public function __construct(public int $position) {}
}
