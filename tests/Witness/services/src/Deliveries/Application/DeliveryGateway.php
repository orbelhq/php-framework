<?php

declare(strict_types=1);

namespace Relay\Deliveries\Application;

interface DeliveryGateway
{
    public function get(string $url): DeliveryView;
}
