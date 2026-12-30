<?php

declare(strict_types=1);

namespace Courier\Deliveries\Application;

use Orbel\Application\Caller;

interface DeliveryQueries
{
    public function getSettings(Caller $caller): DeliverySettingsView;
}
