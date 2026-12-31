<?php

declare(strict_types=1);

use Accounts\Notifications\Application\KeepPhone;
use Orbel\Routing\Route;

Route::post('/v1/phones', KeepPhone::class, 204);
