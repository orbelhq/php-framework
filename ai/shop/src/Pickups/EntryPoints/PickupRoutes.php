<?php

declare(strict_types=1);

use App\Pickups\Application\CollectPickup;
use App\Pickups\Application\PreparePickup;
use App\Users\Application\TeamOnly;
use Orbel\Routing\Route;

Route::post('/v1/pickups', PreparePickup::class, 201)->guard(TeamOnly::class);
Route::post('/v1/pickups/{pickupId}/collect', CollectPickup::class)->guard(TeamOnly::class);
