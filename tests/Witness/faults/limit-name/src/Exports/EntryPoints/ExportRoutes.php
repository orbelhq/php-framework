<?php

declare(strict_types=1);

use LimitName\Exports\Application\StartExport;
use Orbel\Routing\Route;

Route::post('/v1/exports', StartExport::class, 204)->public()->limit('3 per hour', per: 'colour');
