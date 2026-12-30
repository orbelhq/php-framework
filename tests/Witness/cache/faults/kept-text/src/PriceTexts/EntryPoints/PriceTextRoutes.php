<?php

declare(strict_types=1);

use KeptText\PriceTexts\Application\PriceTextQueries;
use Orbel\Routing\Route;

Route::get('/v1/price-texts', PriceTextQueries::class, 'getPriceText')->public();
