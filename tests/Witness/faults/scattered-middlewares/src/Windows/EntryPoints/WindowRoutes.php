<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use ScatteredMiddlewares\Windows\Application\OpenWindow;
use ScatteredMiddlewares\Windows\EntryPoints\WindowMiddleware;

Route::globalMiddleware(WindowMiddleware::class);
Route::post('/v1/windows', OpenWindow::class, 204)->public();
