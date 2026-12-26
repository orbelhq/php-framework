<?php

declare(strict_types=1);

namespace App\Orders;

use Orbel\Data\Tables;

trait ReadsOrdersService
{
    private Tables $tables;

    private OrderResponse $response;
}
