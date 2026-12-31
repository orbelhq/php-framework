<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Relay\Deliveries\Application\GetDelivery;

Route::get('/v1/deliveries', GetDelivery::class)->public();
