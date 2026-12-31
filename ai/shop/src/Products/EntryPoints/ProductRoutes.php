<?php

declare(strict_types=1);

use App\Products\Application\AddProduct;
use App\Products\Application\CorrectProduct;
use App\Products\Application\ProductQueries;
use App\Products\Application\WithdrawProduct;
use App\Users\Application\TeamOnly;
use Orbel\Routing\Route;

Route::post('/v1/products', AddProduct::class, 201)->guard(TeamOnly::class);
Route::get('/v1/products/{productId}', ProductQueries::class, 'getProduct')->public()->etag('version');
Route::patch('/v1/products/{productId}', CorrectProduct::class)->guard(TeamOnly::class)->etag('version');
Route::post('/v1/products/{productId}/withdraw', WithdrawProduct::class)->guard(TeamOnly::class);
