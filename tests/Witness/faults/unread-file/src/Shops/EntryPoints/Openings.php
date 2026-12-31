<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use UnreadFile\Shops\Application\OpenShop;

Route::post('/v1/shops', OpenShop::class, 204)->public();
