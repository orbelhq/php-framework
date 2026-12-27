<?php

declare(strict_types=1);

use App\Orders\OrderController;
use App\Orders\OrderJobs;
use App\Orders\OrderRoutes;
use App\Orders\OrderService;
use App\Orders\Payments;
use App\Sales\Application\SellBook;
use App\Sales\Domain\NoSale;
use App\Sales\Infrastructure\SqlSales;
use App\Sales\SaleModule;
use Doctrine\ORM\EntityRepository;
use Orbel\Doctrine\Entities;
use Orbel\Database\Database;
use Orbel\Foundation\Application;

return static function (Application $app, Entities $entities, Database $database, Payments $payments): void {
    SaleModule::register($app)->problems([NoSale::class => 404]);
    $app->routes(OrderRoutes::all());
    $app->services([
        'controller' => OrderController::class,
        'jobs' => OrderJobs::class,
        'service' => OrderService::class,
        'use' => SellBook::class,
        'sales' => SqlSales::class,
        'pdo' => PDO::class,
        'table' => EntityRepository::class,
    ]);
    pg_connect('host=db');
};
