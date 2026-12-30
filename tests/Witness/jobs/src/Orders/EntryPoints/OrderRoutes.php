<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Printshop\Orders\Application\AddNote;
use Printshop\Orders\Application\OrderQueries;
use Printshop\Orders\Application\PlaceOrder;

Route::post('/v1/orders', PlaceOrder::class, 201)->public();
Route::get('/v1/orders/{orderId}', OrderQueries::class, 'getOrder')->public();
Route::post('/v1/orders/{orderId}/notes', AddNote::class, 204)->public();
