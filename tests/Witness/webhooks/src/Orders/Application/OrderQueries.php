<?php

declare(strict_types=1);

namespace Market\Orders\Application;

use Market\Orders\Domain\OrderId;
use Orbel\Application\Caller;

interface OrderQueries
{
    public function getOrder(Caller $caller, OrderId $orderId): OrderView;
}
