<?php

declare(strict_types=1);

namespace Witness\Visits\EntryPoints\Planning;

use Orbel\Routing\Route;
use Witness\Visits\Application\PlanVisit;

Route::post('/v1/visits', PlanVisit::class, 201)->public();
