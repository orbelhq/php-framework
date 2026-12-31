<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Radio\News\Application\PublishNews;

Route::post('/v1/readers/{readerId}/news', PublishNews::class, 204)->public();
