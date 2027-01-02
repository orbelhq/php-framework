<?php

declare(strict_types=1);

namespace Witness\Visits\EntryPoints\Planning;

use Orbel\Routing\Route;
use Witness\Visits\Application\ChooseVisitLength;
use Witness\Visits\Application\PlanVisit;
use Witness\Visits\Application\VisitQueries;

Route::post('/v1/visits', PlanVisit::class, 201)->public();
Route::get('/v1/visit-lengths', VisitQueries::class, 'getLength')->public();
Route::post('/v1/visit-lengths', ChooseVisitLength::class)->public();
