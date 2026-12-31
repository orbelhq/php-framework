<?php

declare(strict_types=1);

namespace Florist\Statistics\Domain;

use Orbel\Domain\AggregateRoot;

final class ShipmentCount extends AggregateRoot
{
    private function __construct(public readonly ShipmentCountId $id, public private(set) int $total) {}

    public static function start(ShipmentCountId $id): self
    {
        return new self($id, 0);
    }

    public function add(): void
    {
        ++$this->total;
    }
}
