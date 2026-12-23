<?php

declare(strict_types=1);

use App\Orders\OrderController;
use App\Orders\OrderRoutes;
use Orbel\Database\Database;
use Orbel\Foundation\Application;

return static fn(Application $app, Database $database, OrderController $orders): Application => $app
    ->version(1, OrderRoutes::all());
