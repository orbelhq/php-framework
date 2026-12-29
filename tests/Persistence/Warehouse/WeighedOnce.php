<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Application\View;

final readonly class WeighedOnce extends View
{
    public function __construct(public Weight $id) {}
}
