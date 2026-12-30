<?php

declare(strict_types=1);

use Desk\Badges\Application\SignInWithBadge;
use Orbel\Routing\Route;

Route::post('/v1/badge-sessions', SignInWithBadge::class, 201)->public()->limitSignInAttempts('badge');
