<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Domain\ValueObject;

final readonly class Matryoshka extends ValueObject
{
    public function __construct(public string $color, public ?self $inside) {}
}
