<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Welcome\Greetings\Application\GetGreeting;

Route::get('/v1/greeting', GetGreeting::class)->public();
