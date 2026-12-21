<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Model;

#[Model]
final readonly class Category
{
    public int $id;

    public string $name;
}
