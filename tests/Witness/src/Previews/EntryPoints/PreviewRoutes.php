<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Witness\Previews\Application\GetNewVersion;
use Witness\Previews\Application\GetOldVersion;

Route::get('/v1/previews', GetNewVersion::class)->public()->feature('preview');
Route::get('/v1/quotes', GetNewVersion::class)->public()->feature('preview', otherwise: GetOldVersion::class);
