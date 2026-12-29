<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Domain\ValueObject;

final readonly class Shelf extends ValueObject
{
    public function __construct(public int $value) {}
}
