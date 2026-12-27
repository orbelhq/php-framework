<?php

declare(strict_types=1);

namespace App\Orders;

use Orbel\Doctrine\Entities;

final readonly class ThreeService
{
    public function __construct(private Entities $entities) {}
}

final readonly class ThreeController
{
    public function __construct(private Entities $entities) {}
}

final readonly class ThreeRows
{
    public function __construct(private Entities $entities) {}
}
