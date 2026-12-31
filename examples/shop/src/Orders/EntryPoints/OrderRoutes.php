<?php

declare(strict_types=1);

use App\Orders\Application\CancelOrder;
use App\Orders\Application\OrderQueries;
use App\Orders\Application\PlaceOrder;
use App\Orders\Application\ShipOrder;
use App\Users\Application\TeamOnly;
use Orbel\Routing\Route;

Route::post('/v1/orders', PlaceOrder::class, 201);
Route::get('/v1/orders', OrderQueries::class, 'listOrders');
Route::get('/v1/orders/{orderId}', OrderQueries::class, 'getOrder');
Route::post('/v1/orders/{orderId}/cancel', CancelOrder::class);
Route::post('/v1/orders/{orderId}/ship', ShipOrder::class)->guard(TeamOnly::class);
