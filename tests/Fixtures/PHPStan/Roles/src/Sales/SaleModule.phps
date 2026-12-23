<?php

declare(strict_types=1);

namespace App\Sales;

use App\Sales\Http\SaleRoutes;
use App\Sales\Infrastructure\SqlSales;
use Orbel\Foundation\Application;

final class SaleModule
{
    public static function register(Application $app): Application
    {
        $app->container->bind(Domain\Sales::class, SqlSales::class);

        return $app->version(1, SaleRoutes::all());
    }
}
