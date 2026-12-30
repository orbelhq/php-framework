<?php

declare(strict_types=1);

namespace Orbel\Tests\Routing\Library;

use Orbel\Routing\Route;

Route::post('/v1/books', AddBook::class, 201)->public()->etag('version')->header('X-Shelf', 'shelf');
Route::get('/v1/books', BookQueries::class, 'listBooks')->public()->maxPageSize(500);
Route::get('/v1/loans', BookQueries::class, 'listLoans')->public();
Route::get('/v1/books/{bookId}/chapters/{chapter}', BookQueries::class, 'getBook')->public()->etag('version');
Route::post('/v1/books/{bookId}/chapters/{chapter}/mark', MarkChapter::class)->public();
Route::search('/v1/books', BookQueries::class, 'listBooks')->public();
Route::delete('/v1/books/{bookId}', RemoveBook::class)->public();
Route::get('/v1/secrets', BookQueries::class, 'listLoans');
