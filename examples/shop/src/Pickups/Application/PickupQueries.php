<?php

declare(strict_types=1);

namespace App\Pickups\Application;

use App\Pickups\Domain\PickupId;
use Orbel\Application\Caller;

interface PickupQueries
{
    public function getRecipient(Caller $caller, PickupId $pickupId): Recipient;
}
