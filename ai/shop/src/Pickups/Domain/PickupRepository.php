<?php

declare(strict_types=1);

namespace App\Pickups\Domain;

interface PickupRepository
{
    public function getAny(PickupId $id): Pickup;

    public function save(Pickup $pickup): void;
}
