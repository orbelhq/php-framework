<?php

declare(strict_types=1);

namespace Bootstrap\Middleware;

use App\Orders\OrderRoutes;
use App\Orders\OrderService;
use Orbel\Database\Database;
use Psr\Log\LoggerInterface;

final class Audit
{
    public function __construct(private Database $database, private OrderService $orders) {}

    public function record(OrderRoutes $routes, LoggerInterface $logger): void {}
}
