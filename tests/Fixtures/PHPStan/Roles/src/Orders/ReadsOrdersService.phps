<?php

declare(strict_types=1);

namespace App\Orders;

use Orbel\Doctrine\Entities;

trait ReadsOrdersService
{
    private Entities $entities;

    private OrderResponse $response;
}
