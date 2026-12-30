<?php

declare(strict_types=1);

use Accounts\Users\Application\ChangePassword;
use Accounts\Users\Application\SignIn;
use Orbel\Routing\Route;

Route::post('/v1/sessions', SignIn::class, 201)->public()->limitSignInAttempts('email');
Route::post('/v1/password-changes', ChangePassword::class, 204);
