<?php

declare(strict_types=1);

namespace Florist\Orders\Application;

use Florist\Orders\Domain\OrderId;
use Orbel\Application\Caller;

interface OrderQueries
{
    public function getRecipient(Caller $caller, OrderId $orderId): Recipient;
}
