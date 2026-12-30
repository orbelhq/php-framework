<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Witness\Measurements\Application\Measure;
use Witness\Measurements\Application\MeasurementQueries;

Route::post('/v1/measurements', Measure::class, 201)->public();
Route::get('/v1/measurements/{measurementId}', MeasurementQueries::class, 'getMeasurement')->public();
