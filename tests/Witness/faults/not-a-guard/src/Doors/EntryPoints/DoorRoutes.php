<?php

declare(strict_types=1);

use NotAGuard\Doors\Application\OpenDoor;
use NotAGuard\Doors\Application\SignIn;
use NotAGuard\Doors\Application\TeamOnly;
use Orbel\Routing\Route;

Route::post('/v1/sessions', SignIn::class, 201)->public()->limitSignInAttempts('email');
Route::post('/v1/doors', OpenDoor::class, 204)->guard(TeamOnly::class);
