<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Relay\Calls\Application\MakeCall;

Route::post('/v1/calls', MakeCall::class)->public()->outsideTransaction();
Route::post('/v1/long-calls', MakeCall::class)->public()->outsideTransaction()->timeout('20 seconds');
