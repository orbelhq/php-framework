<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Pricing\Prices\Application\ImportPrices;

Route::post('/v1/price-imports', ImportPrices::class, 204)->public()->outsideTransaction();
