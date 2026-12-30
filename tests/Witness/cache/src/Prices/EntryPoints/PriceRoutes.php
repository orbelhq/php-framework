<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Pricing\Prices\Application\ChangePrice;
use Pricing\Prices\Application\ImportPrices;
use Pricing\Prices\Application\PriceQueries;
use Pricing\Prices\Application\ReadingQueries;
use Pricing\Prices\Application\RefusePrice;
use Pricing\Prices\Application\StorePrice;

Route::post('/v1/prices', StorePrice::class, 201)->public();
Route::get('/v1/prices', ReadingQueries::class, 'listPrices')->public();
Route::get('/v1/prices/{priceId}', PriceQueries::class, 'getPrice')->public();
Route::get('/v1/prices/{priceId}/brief-readings', PriceQueries::class, 'getBriefReading')->public();
Route::get('/v1/prices/{priceId}/long-readings', PriceQueries::class, 'getLongReading')->public();
Route::get('/v1/prices/{priceId}/slow-readings', PriceQueries::class, 'getSlowReading')->public();
Route::get('/v1/prices/{priceId}/large-readings', PriceQueries::class, 'getLargeReading')->public();
Route::get('/v1/prices/{priceId}/oversized-readings', PriceQueries::class, 'getOversizedReading')->public();
Route::get('/v1/prices/{priceId}/listed-readings', ReadingQueries::class, 'getTwoReadings')->public();
Route::get('/v1/prices/{priceId}/plain-readings', ReadingQueries::class, 'getPlainReading')->public();
Route::get('/v1/prices/{priceId}/described-readings', ReadingQueries::class, 'getDescribedReading')->public();
Route::get('/v1/prices/{priceId}/instant-readings', ReadingQueries::class, 'getInstantReading')->public();
Route::get('/v1/prices/{priceId}/too-long-readings', ReadingQueries::class, 'getTooLongReading')->public();
Route::get('/v1/prices/{priceId}/copies', PriceQueries::class, 'getPrice')->public()->fromReplica();
Route::post('/v1/prices/{priceId}/changes', ChangePrice::class, 204)->public();
Route::post('/v1/prices/{priceId}/refused-changes', RefusePrice::class, 204)->public();
Route::post('/v1/price-imports', ImportPrices::class, 204)->public()->outsideTransaction();
