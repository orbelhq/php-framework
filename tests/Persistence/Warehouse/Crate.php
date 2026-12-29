<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use DateTimeImmutable;
use Orbel\Domain\AggregateRoot;
use Orbel\Domain\ListOf;

final class Crate extends AggregateRoot
{
    /** @param list<Box> $boxes */
    public function __construct(
        public readonly CrateId $id,
        public private(set) Label $label,
        public readonly DateTimeImmutable $packedAt,
        #[ListOf(Box::class)]
        public private(set) array $boxes = [],
        public private(set) ?Price $price = null,
        public private(set) CrateState $state = CrateState::Open,
        private bool $isFragile = false,
    ) {}

    public function rename(Label $label): void
    {
        $this->label = $label;
    }

    public function close(?Price $price): void
    {
        $this->state = CrateState::Closed;
        $this->price = $price;
        $this->isFragile = !$this->isFragile;
    }

    /** @param list<Box> $boxes */
    public function pack(array $boxes): void
    {
        $this->boxes = $boxes;
    }
}
