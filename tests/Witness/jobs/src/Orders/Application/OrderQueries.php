<?php

declare(strict_types=1);

namespace Printshop\Orders\Application;

use Orbel\Application\Caller;
use Printshop\Orders\Domain\OrderId;

interface OrderQueries
{
    public function getOrder(Caller $caller, OrderId $orderId): OrderView;
}
