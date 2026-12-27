<?php

declare(strict_types=1);

namespace App\Sales\Application;

use App\Orders\Infrastructure\SqlOrders;
use App\Orders\OrderService;
use App\Sales\Domain\Sale;
use App\Sales\Interfaces\SaleParams;
use App\Sales\Infrastructure\SqlSales;
use Orbel\Database\Database;
use Orbel\Http\Created;
use Psr\Log\LoggerInterface;

final class SaleService
{
    public function __construct(private Sale $sale, private SqlSales $sales, private Database $database) {}

    public function sell(SaleParams $params, OrderService $orders, SqlOrders $other): Created {}

    public function logged(LoggerInterface $logger): void {}
}
