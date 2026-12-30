<?php

declare(strict_types=1);

use Energy\Meters\Application\ChangeMeterState;
use Energy\Meters\Application\ReadingQueries;
use Orbel\Routing\Route;

Route::post('/v1/meter-states', ChangeMeterState::class, 204)->public();
Route::get('/v1/readings', ReadingQueries::class, 'listReadings')->public();
