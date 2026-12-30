<?php

declare(strict_types=1);

use Bookshop\Buyers\Application\SignIn;
use Orbel\Routing\Route;

Route::post('/v1/sessions', SignIn::class, 201)->public()->limitSignInAttempts('name');
