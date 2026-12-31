<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Orbel\Security\ApiKeys\ApiKeys;
use PlainPayments\Users\Application\AdminOnly;
use PlainPayments\Users\Application\ChangeRole;
use PlainPayments\Users\Application\CloseProfile;
use PlainPayments\Users\Application\CreateUser;
use PlainPayments\Users\Application\EndSessions;
use PlainPayments\Users\Application\GreetAdmin;
use PlainPayments\Users\Application\ShowProfile;
use PlainPayments\Users\Application\SignIn;
use PlainPayments\Users\Application\SuspendUser;

Route::post('/v1/users', CreateUser::class, 201)->public();
Route::post('/v1/users/{userId}/change-role', ChangeRole::class, 204)->public();
Route::post('/v1/users/{userId}/end-sessions', EndSessions::class, 204);
Route::post('/v1/users/{userId}/suspend', SuspendUser::class, 204);
Route::post('/v1/sessions', SignIn::class, 201)->public()->limitSignInAttempts('userId');
Route::get('/v1/profiles/current', ShowProfile::class)->accepts(ApiKeys::class);
Route::get('/v1/private-profiles/current', ShowProfile::class);
Route::post('/v1/profiles/current/close', CloseProfile::class, 204)->recentLogin();
Route::post('/v1/admin-greetings', GreetAdmin::class, 204)->accepts(ApiKeys::class)->guard(AdminOnly::class);
