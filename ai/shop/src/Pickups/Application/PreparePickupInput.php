<?php

declare(strict_types=1);

namespace App\Pickups\Application;

use App\Pickups\Domain\OrderId;
use App\Pickups\Domain\PhoneNumber;
use Orbel\Validation\Example;
use Orbel\Validation\Length;

final class PreparePickupInput
{
    public OrderId $orderId;

    #[Length(1, 10)]
    public string $locker;

    #[Example('+33612345678')]
    public PhoneNumber $phone;
}
