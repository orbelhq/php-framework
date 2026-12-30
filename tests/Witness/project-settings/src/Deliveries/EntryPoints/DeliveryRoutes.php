<?php

declare(strict_types=1);

use Courier\Deliveries\Application\DeliveryQueries;
use Orbel\Routing\Route;

Route::get('/v1/delivery-settings', DeliveryQueries::class, 'getSettings')->public();
