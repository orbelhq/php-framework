<?php

declare(strict_types=1);

use BothKindsOfKeys\Greetings\Application\Greet;
use Orbel\Routing\Route;
use Orbel\Security\ApiKeys\ApiKeys;
use Orbel\Security\ApiKeys\SignedRequests;

Route::post('/v1/greetings', Greet::class, 204)->accepts(ApiKeys::class)->accepts(SignedRequests::class);
