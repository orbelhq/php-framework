<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use SessionsOutsideAction\Doors\Application\SignIn;

Route::post('/v1/sessions', SignIn::class, 201)->public()->limitSignInAttempts('email');
