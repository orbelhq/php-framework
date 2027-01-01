<?php

declare(strict_types=1);

use Accounts\Users\Application\AdminOnly;
use Accounts\Users\Application\ChangePassword;
use Accounts\Users\Application\CreateUser;
use Accounts\Users\Application\GeneratePassword;
use Accounts\Users\Application\Greet;
use Accounts\Users\Application\SignIn;
use Accounts\Users\Application\TeamOnly;
use Orbel\Routing\Route;

Route::post('/v1/sessions', SignIn::class, 201)->public()->limitSignInAttempts('email');
Route::post('/v1/password-changes', ChangePassword::class, 204);
Route::post('/v1/generated-passwords', GeneratePassword::class)->public();
Route::post('/v1/users', CreateUser::class, 201)->guard(AdminOnly::class)->limit('1 per hour');
Route::post('/v1/team-greetings', Greet::class, 204)->guard(TeamOnly::class);
Route::post('/v1/team-admin-greetings', Greet::class, 204)->guard(TeamOnly::class)->guard(AdminOnly::class);
Route::post('/v1/admin-team-greetings', Greet::class, 204)->guard(AdminOnly::class)->guard(TeamOnly::class);
Route::post('/v1/preview-greetings', Greet::class, 204)->feature('preview');
