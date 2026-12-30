<?php

declare(strict_types=1);

use ClosedRoute\Secrets\Application\TellSecret;
use Orbel\Routing\Route;

Route::post('/v1/secrets', TellSecret::class, 204);
