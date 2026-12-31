<?php

declare(strict_types=1);

use Errands\Calls\Application\RequestCall;
use Orbel\Routing\Route;

Route::post('/v1/calls', RequestCall::class, 201)->public();
