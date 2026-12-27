<?php

declare(strict_types=1);

namespace App\Sales\Interfaces;

use App\Sales\Infrastructure\SqlSales;
use App\Sales\Application\SellBook;
use Orbel\Doctrine\Entities;
use Psr\Http\Message\ServerRequestInterface;

final class Clock
{
    public function of(ServerRequestInterface $request, SellBook $use, SqlSales $sales, Entities $entities): void {}
}
