<?php

declare(strict_types=1);

namespace App\Sales\Http;

use App\Sales\Infrastructure\SqlSales;
use App\Sales\Application\SellBook;
use Orbel\Data\Tables;
use Psr\Http\Message\ServerRequestInterface;

final class Clock
{
    public function of(ServerRequestInterface $request, SellBook $use, SqlSales $sales, Tables $tables): void {}
}
