<?php

declare(strict_types=1);

use BothKindsOfKeys\Greetings\Application\Greet;
use Orbel\ApiKeys\ApiKeys;
use Orbel\ApiKeys\SignedRequests;
use Orbel\Routing\Route;

Route::post('/v1/greetings', Greet::class, 204)->accepts(ApiKeys::class)->accepts(SignedRequests::class);
