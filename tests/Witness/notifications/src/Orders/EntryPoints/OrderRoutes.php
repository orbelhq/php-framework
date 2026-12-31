<?php

declare(strict_types=1);

use Florist\Orders\Application\ChangePhone;
use Florist\Orders\Application\PayOrder;
use Florist\Orders\Application\PlaceOrder;
use Florist\Orders\Application\ShipOrder;
use Orbel\Routing\Route;

Route::post('/v1/orders', PlaceOrder::class, 201)->public();
Route::post('/v1/orders/{orderId}/phones', ChangePhone::class, 204)->public();
Route::post('/v1/orders/{orderId}/shipments', ShipOrder::class, 204)->public();
Route::post('/v1/orders/{orderId}/payments', PayOrder::class, 204)->public();
