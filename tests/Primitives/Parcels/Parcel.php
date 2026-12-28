<?php

declare(strict_types=1);

namespace Orbel\Kernel\Tests\Primitives\Parcels;

use Orbel\Kernel\Primitives\AggregateRoot;
use Orbel\Kernel\Primitives\Conflict;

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
        Conflict::when($this->isLost, 'parcel_lost', 'The parcel is lost.');

        if ($this->isShipped) {
            return;
        }

        $this->isShipped = true;
        $this->record(new ParcelShipped($this->id));
    }
}
