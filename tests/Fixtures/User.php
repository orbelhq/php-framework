<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Data\Model;

#[Model]
final readonly class User
{
    public int $id;

    public string $name;
}
