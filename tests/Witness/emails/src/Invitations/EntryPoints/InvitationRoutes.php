<?php

declare(strict_types=1);

use Banquet\Invitations\Application\InviteGuest;
use Orbel\Routing\Route;

Route::post('/v1/invitations', InviteGuest::class, 201)->public();
