<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use Orbel\Data\Model;

#[Model]
final readonly class Tag
{
    public int $id;

    public string $name;

    public int $uses;
}
