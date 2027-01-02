<?php

declare(strict_types=1);

use Exchange\Payments\Application\ConvertPayment;
use Exchange\Payments\Application\SuspendTeller;
use Orbel\Routing\Route;

Route::post('/v1/conversions', ConvertPayment::class, 200)->public();
Route::post('/v1/suspensions', SuspendTeller::class, 204)->public();
