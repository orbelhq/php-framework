<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

final readonly class Tag
{
    public function __construct(public int $id, public string $name, public int $uses) {}
}
