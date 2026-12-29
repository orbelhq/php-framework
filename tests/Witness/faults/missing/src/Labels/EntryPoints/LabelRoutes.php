<?php

declare(strict_types=1);

use Missing\Labels\Application\PrintLabel;
use Orbel\Routing\Route;

Route::get('/v1/labels', PrintLabel::class)->public();
