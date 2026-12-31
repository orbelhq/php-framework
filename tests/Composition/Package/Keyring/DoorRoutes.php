<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Orbel\Tests\Composition\Package\Keyring\LoseKey;

Route::delete('/v1/keys/{userId}', LoseKey::class);
