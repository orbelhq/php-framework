<?php

declare(strict_types=1);

use Accounts\Reminders\Application\WriteReminder;
use Orbel\Routing\Route;

Route::post('/v1/reminders', WriteReminder::class, 201);
