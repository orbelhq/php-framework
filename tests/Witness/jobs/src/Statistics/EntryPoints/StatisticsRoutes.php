<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Printshop\Statistics\Application\NoteCountQueries;

Route::get('/v1/note-counts/{orderId}', NoteCountQueries::class, 'getCount')->public();
