<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use StaticVariable\Counts\Application\ShowCount;

Route::get('/v1/counts', ShowCount::class)->public();
