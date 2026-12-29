<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain;

use Orbel\Domain\ValueObject;
use Witness\Parcels\Domain\Errors\ParcelAlreadyClosed;

final readonly class Handling extends ValueObject
{
    public function __construct(
        public int $priority,
        public int $grams = 0,
        public ParcelStatus $status = ParcelStatus::Open,
    ) {}

    public function prioritized(int $priority): self
    {
        return new self($priority, $this->grams, $this->status);
    }

    public function weighed(int $grams): self
    {
        return new self($this->priority, $this->grams + $grams, $this->status);
    }

    public function closed(): self
    {
        ParcelAlreadyClosed::when($this->status === ParcelStatus::Closed);

        return new self($this->priority, $this->grams, ParcelStatus::Closed);
    }
}
