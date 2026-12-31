<?php

declare(strict_types=1);

use Florist\Statistics\Application\ShipmentCountQueries;
use Orbel\Routing\Route;

Route::get('/v1/shipment-counts/{orderId}', ShipmentCountQueries::class, 'getCount')->public();
