<?php

declare(strict_types=1);

use Accounts\Trials\Application\Pause;
use Orbel\Routing\Route;

Route::post('/v1/pauses', Pause::class, 204)->outsideTransaction();
