<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Domain\Parcels;

use Orbel\Kernel\Domain\AggregateRoot;

final class Parcel extends AggregateRoot
{
    private bool $isShipped = false;

    private bool $isLost = false;

    public function __construct(private readonly ParcelId $id) {}

    public function lose(): void
    {
        $this->isLost = true;
    }

    public function ship(): void
    {
        ParcelLost::when($this->isLost);

        if ($this->isShipped) {
            return;
        }

        $this->isShipped = true;
        $this->record(new ParcelShipped($this->id));
    }
}
