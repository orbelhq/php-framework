<?php

declare(strict_types=1);

use Newsroom\News\Application\PublishNews;
use Orbel\Routing\Route;

Route::post('/v1/readers/{readerId}/news', PublishNews::class, 204)->public();
