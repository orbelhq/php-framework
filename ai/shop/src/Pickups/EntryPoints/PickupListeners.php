<?php

declare(strict_types=1);

use App\Pickups\Application\PickupPreparedNotification;
use Orbel\Jobs\Listen;

Listen::to('PickupPrepared', PickupPreparedNotification::class);
