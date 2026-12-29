<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use DateTimeImmutable;

final readonly class Box
{
    public function __construct(
        public BoxId $id,
        public Weight $weight,
        public ?Price $price = null,
        public ?DateTimeImmutable $sealedAt = null,
        public bool $isFull = false,
        public CrateState $state = CrateState::Open,
    ) {}
}
