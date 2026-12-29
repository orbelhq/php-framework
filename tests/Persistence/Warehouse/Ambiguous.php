<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Domain\AggregateRoot;

final class Ambiguous extends AggregateRoot
{
    public function __construct(
        public readonly string $id,
        public readonly Price $price,
        public readonly string $priceCurrency,
    ) {}
}
