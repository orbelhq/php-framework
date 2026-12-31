<?php

declare(strict_types=1);

use NoSmsCompany\Flowers\Application\FlowerGrownNotification;
use Orbel\Jobs\Listen;

Listen::to('FlowerGrown', FlowerGrownNotification::class);
