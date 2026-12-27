<?php

declare(strict_types=1);

namespace App\Sales\Infrastructure;

use App\Sales\Application\SellBook;
use App\Sales\Domain\Sale;
use App\Sales\Interfaces\SaleResponse;
use App\Sales\SaleModule;
use Orbel\Database\Database;
use Psr\Http\Client\ClientInterface;

final readonly class SqlSales
{
    public function __construct(private Database $database, private ClientInterface $client) {}

    public function save(Sale $sale, SellBook $use, SaleResponse $response, SaleModule $module): void {}
}
