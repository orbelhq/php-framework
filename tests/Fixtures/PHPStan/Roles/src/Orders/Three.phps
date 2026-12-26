<?php

declare(strict_types=1);

namespace App\Orders;

use Orbel\Data\Tables;

final readonly class ThreeService
{
    public function __construct(private Tables $tables) {}
}

final readonly class ThreeController
{
    public function __construct(private Tables $tables) {}
}

final readonly class ThreeRows
{
    public function __construct(private Tables $tables) {}
}
