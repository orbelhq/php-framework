<?php

declare(strict_types=1);

use LimitText\Exports\Application\StartExport;
use Orbel\Routing\Route;

Route::post('/v1/exports', StartExport::class, 204)->public()->limit('ten per hour');
