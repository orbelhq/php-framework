<?php

declare(strict_types=1);

use App\Users\Application\SuspendUser;
use App\Users\Application\TeamOnly;
use Orbel\Routing\Route;

Route::post('/v1/users/{userId}/suspend', SuspendUser::class)->guard(TeamOnly::class);
