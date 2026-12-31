<?php

declare(strict_types=1);

use Florist\Orders\Application\OrderPaidNotification;
use Florist\Orders\Application\OrderShippedNotification;
use Orbel\Jobs\Listen;

Listen::to('OrderShipped', OrderShippedNotification::class)->timeout('20 seconds');
Listen::to('OrderPaid', OrderPaidNotification::class)->within('3 seconds');
