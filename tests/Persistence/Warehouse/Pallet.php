<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Domain\AggregateRoot;

final class Pallet extends AggregateRoot
{
    public function __construct(public readonly string $label) {}
}
