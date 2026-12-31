<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Paperwork\Documents\Application\AddArchive;
use Paperwork\Documents\Application\AddDocument;
use Paperwork\Documents\Application\AddPicture;
use Paperwork\Documents\Application\AddReport;
use Paperwork\Documents\Application\DocumentQueries;
use Paperwork\Documents\Application\RemoveDocument;
use Paperwork\Documents\Application\RemoveFile;
use Paperwork\Documents\Application\ReplaceFile;
use Paperwork\Documents\Application\ShareFile;
use Paperwork\Documents\Application\SignIn;

Route::post('/v1/sessions', SignIn::class, 201)->public()->limitSignInAttempts('userId');
Route::post('/v1/documents', AddDocument::class, 201);
Route::post('/v1/archives', AddArchive::class, 201);
Route::post('/v1/pictures', AddPicture::class, 201);
Route::file('/v1/documents/{documentId}/file', DocumentQueries::class, 'getFile');
Route::file('/v1/pictures/{documentId}/file', DocumentQueries::class, 'getPicture')->public();
Route::post('/v1/reports', AddReport::class, 201);
Route::post('/v1/documents/{documentId}/replace-file', ReplaceFile::class, 204);
Route::post('/v1/documents/{documentId}/share-file', ShareFile::class, 204);
Route::post('/v1/documents/{documentId}/remove-file', RemoveFile::class, 204);
Route::post('/v1/documents/{documentId}/remove', RemoveDocument::class, 204);
