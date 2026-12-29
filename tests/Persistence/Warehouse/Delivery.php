<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Domain\AggregateRoot;

final class Delivery extends AggregateRoot
{
    /**
     * @param list<Price> $prices
     * @param ?array<mixed> $boxes
     */
    public function __construct(public readonly array $prices, public readonly ?array $boxes) {}
}
