<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

final readonly class Box
{
    public function __construct(public BoxId $id, public Weight $weight, public ?Price $price = null) {}
}
