<?php

declare(strict_types=1);

use Hidden\Counts\Application\ShowCount;
use Orbel\Routing\Route;

Route::get('/v1/counts', ShowCount::class)->public();
