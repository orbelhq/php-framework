<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use UnlimitedSignIn\Users\Application\SignIn;

Route::post('/v1/sessions', SignIn::class, 201)->public();
