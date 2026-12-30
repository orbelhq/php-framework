<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use ScatteredMiddlewares\Doors\Application\OpenDoor;
use ScatteredMiddlewares\Doors\EntryPoints\DoorMiddleware;

Route::globalMiddleware(DoorMiddleware::class);
Route::post('/v1/doors', OpenDoor::class, 204)->public();
