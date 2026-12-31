<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Orbel\Security\ApiKeys\ApiKeys;
use Payments\Users\Application\AdminOnly;
use Payments\Users\Application\ChangeRole;
use Payments\Users\Application\CloseProfile;
use Payments\Users\Application\CreateUser;
use Payments\Users\Application\EndSessions;
use Payments\Users\Application\GreetAdmin;
use Payments\Users\Application\ShowProfile;
use Payments\Users\Application\SignIn;
use Payments\Users\Application\SuspendUser;
use Payments\Users\Infrastructure\BadgeCallers;

Route::post('/v1/users', CreateUser::class, 201)->public();
Route::post('/v1/users/{userId}/change-role', ChangeRole::class, 204)->public();
Route::post('/v1/users/{userId}/end-sessions', EndSessions::class, 204);
Route::post('/v1/users/{userId}/suspend', SuspendUser::class, 204);
Route::post('/v1/sessions', SignIn::class, 201)->public()->limitSignInAttempts('userId');
Route::get('/v1/profiles/current', ShowProfile::class)->accepts(ApiKeys::class);
Route::get('/v1/private-profiles/current', ShowProfile::class);
Route::post('/v1/profiles/current/close', CloseProfile::class, 204)->recentLogin();
Route::post('/v1/admin-greetings', GreetAdmin::class, 204)->accepts(ApiKeys::class)->guard(AdminOnly::class);
Route::get('/v1/badge-profiles/current', ShowProfile::class)->accepts(BadgeCallers::class);
Route::post('/v1/badge-admin-greetings', GreetAdmin::class, 204)
    ->accepts(BadgeCallers::class)
    ->guard(AdminOnly::class);
