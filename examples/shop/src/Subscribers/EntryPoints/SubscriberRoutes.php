<?php

declare(strict_types=1);

use App\Subscribers\Application\AddSubscriber;
use App\Users\Application\TeamOnly;
use Orbel\Routing\Route;

Route::post('/v1/subscribers', AddSubscriber::class, 201)->guard(TeamOnly::class);
