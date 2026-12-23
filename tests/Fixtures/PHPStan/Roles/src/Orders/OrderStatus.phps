<?php

declare(strict_types=1);

namespace App\Orders;

use Orbel\Http\HttpException;

/**
 * A class with no role of its own: it may use what it needs, except the answers of its domain.
 */
final readonly class OrderStatus
{
    public function __construct(private OrderService $service, private OrderResponse $response) {}

    public function refused(): HttpException {}
}
