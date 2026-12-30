<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Printshop\Printing\Application\ChangePrinterState;
use Printshop\Printing\Application\PrintedPageQueries;

Route::get('/v1/printed-pages/{orderId}', PrintedPageQueries::class, 'getPage')->public();
Route::post('/v1/printer-states', ChangePrinterState::class, 204)->public();
