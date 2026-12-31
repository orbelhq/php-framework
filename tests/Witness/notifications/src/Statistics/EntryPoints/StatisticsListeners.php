<?php

declare(strict_types=1);

use Florist\Statistics\Application\CountShipment;
use Orbel\Jobs\Listen;

Listen::to('OrderShipped', CountShipment::class);
