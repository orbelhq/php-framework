<?php

declare(strict_types=1);

namespace App\Pickups\Application;

use App\Pickups\Domain\Pickup;
use App\Pickups\Domain\PickupId;
use App\Pickups\Domain\PickupRepository;
use Orbel\Application\Caller;

final readonly class PreparePickup
{
    public function __construct(private PickupRepository $pickups) {}

    public function run(Caller $caller, PreparePickupInput $input): PickupView
    {
        $pickup = Pickup::prepare(PickupId::new(), $input->orderId, $input->locker, $input->phone);
        $this->pickups->save($pickup);

        return PickupView::of($pickup);
    }
}
