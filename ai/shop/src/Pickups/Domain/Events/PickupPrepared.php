<?php

declare(strict_types=1);

namespace App\Pickups\Domain\Events;

use App\Pickups\Domain\PickupId;

final readonly class PickupPrepared
{
    public function __construct(public PickupId $pickupId) {}
}
