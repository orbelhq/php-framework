<?php

declare(strict_types=1);

use Accounts\Notes\Application\NoteQueries;
use Accounts\Notes\Application\WriteNote;
use Orbel\Routing\Route;

Route::post('/v1/notes', WriteNote::class, 201);
Route::get('/v1/notes/{noteId}', NoteQueries::class, 'getNote');
