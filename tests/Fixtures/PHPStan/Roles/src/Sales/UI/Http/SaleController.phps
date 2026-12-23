<?php

declare(strict_types=1);

namespace App\Sales\UI\Http;

use App\Sales\Application\SellBook;
use App\Sales\Domain\Sale;
use App\Sales\Infrastructure\SqlSales;
use Orbel\Database\Database;
use Orbel\Http\Created;

final class SaleController
{
    public function __construct(private SellBook $use, private SqlSales $sales, private Database $database) {}

    public function sell(Sale $sale): Created {}
}
