<?php

declare(strict_types=1);

use Bookshop\Orders\Application\CancelOrder;
use Bookshop\Orders\Application\OrderQueries;
use Bookshop\Orders\Application\PlaceOrder;
use Bookshop\Orders\Application\RenameOrder;
use Orbel\Routing\Route;

Route::post('/v1/orders', PlaceOrder::class, 201)->etag('version')->outsideTransaction();
Route::get('/v1/orders/{orderId}', OrderQueries::class, 'getOrder')->public()->etag('version');
Route::patch('/v1/orders/{orderId}', RenameOrder::class)->etag('version');
Route::delete('/v1/orders/{orderId}', CancelOrder::class);
