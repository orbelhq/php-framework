<?php

declare(strict_types=1);

namespace App\Pickups\Application;

use App\Pickups\Domain\PickupId;
use App\Pickups\Domain\PickupRepository;
use Orbel\Application\Caller;

final readonly class CollectPickup
{
    public function __construct(private PickupRepository $pickups) {}

    public function run(Caller $caller, PickupId $pickupId): PickupView
    {
        $pickup = $this->pickups->getAny($pickupId);
        $pickup->collect($caller->now);
        $this->pickups->save($pickup);

        return PickupView::of($pickup);
    }
}
