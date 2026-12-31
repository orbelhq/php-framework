<?php

declare(strict_types=1);

use Accounts\Notes\Application\Greet;
use Accounts\Notes\Application\NoteQueries;
use Accounts\Notes\Application\WriteAuthoredNote;
use Accounts\Notes\Application\WriteNote;
use Accounts\Notes\Application\WriteRefusedNote;
use Accounts\Notes\Application\WriteTaggedNote;
use Orbel\Routing\Route;

Route::post('/v1/notes', WriteNote::class, 201);
Route::post('/v1/refused-notes', WriteRefusedNote::class, 201);
Route::post('/v1/tagged-notes', WriteTaggedNote::class, 201);
Route::post('/v1/authored-notes', WriteAuthoredNote::class, 201);
Route::get('/v1/notes/{noteId}', NoteQueries::class, 'getNote');
Route::get('/v1/notes/{noteId}/copies', NoteQueries::class, 'getNote')->fromReplica();
Route::get('/v1/note-counts', NoteQueries::class, 'countNotes')->public();
Route::post('/v1/greetings', Greet::class, 204)->public();
Route::post('/v1/recent-greetings', Greet::class, 204)->recentLogin();
