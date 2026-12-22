<?php

declare(strict_types=1);

namespace Orbel\ServerTests;

use Orbel\Data\Repository;

/**
 * @extends Repository<Order>
 */
final class OrderRepository extends Repository
{
    protected string $model = Order::class;
}
