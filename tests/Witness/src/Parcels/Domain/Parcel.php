<?php

declare(strict_types=1);

namespace Witness\Parcels\Domain;

use Orbel\Domain\AggregateRoot;
use Orbel\Domain\ListOf;

final class Parcel extends AggregateRoot
{
    /** @param list<ParcelLine> $lines */
    public function __construct(
        public readonly ParcelId $id,
        public readonly Sending $sending,
        public private(set) string $label,
        public private(set) Handling $handling,
        public readonly ?Money $insurance,
        public readonly ?Floor $floor,
        #[ListOf(ParcelLine::class)]
        public private(set) array $lines,
    ) {}

    public function correct(?string $label, ?int $priority): void
    {
        $this->label = $label ?? $this->label;
        $this->handling = $this->handling->prioritized($priority ?? $this->handling->priority);
    }

    /** @param list<ParcelLine> $lines */
    public function repack(array $lines): void
    {
        $this->lines = $lines;
    }

    public function weigh(int $grams): void
    {
        $this->handling = $this->handling->weighed($grams);
    }

    public function close(): void
    {
        $this->handling = $this->handling->closed();
    }
}
