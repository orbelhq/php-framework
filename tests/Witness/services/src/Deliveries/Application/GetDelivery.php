<?php

declare(strict_types=1);

namespace Relay\Deliveries\Application;

use Orbel\Application\Caller;

final readonly class GetDelivery
{
    public function __construct(private DeliveryGateway $deliveries) {}

    public function run(Caller $caller, GetDeliveryInput $input): DeliveryView
    {
        return $this->deliveries->get($input->url);
    }
}
