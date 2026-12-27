<?php

declare(strict_types=1);

namespace App\Sales;

use App\Sales\Interfaces\SaleRoutes;
use App\Sales\Infrastructure\SqlSales;
use Orbel\Foundation\Application;
use Orbel\Routing\Group;
use Orbel\Routing\Route;

final class SaleModule
{
    /**
     * @return list<Route|Group>
     */
    public static function routes(Application $app): array
    {
        $app->services([Domain\Sales::class => SqlSales::class]);

        return SaleRoutes::all();
    }
}
