<?php

declare(strict_types=1);

use App\Badges\Application\GiveBadge;
use App\Badges\Application\SignInWithBadge;
use App\Users\Application\TeamOnly;
use Orbel\Routing\Route;

Route::post('/v1/badges', GiveBadge::class, 201)->guard(TeamOnly::class);
Route::post('/v1/badge-sessions', SignInWithBadge::class, 201)->public()->limitSignInAttempts('badge');
