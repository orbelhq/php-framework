<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Orbel\Security\ApiKeys\SignedRequests;
use Payments\Transfers\Application\SendTransfer;
use Payments\Transfers\Application\TransferQueries;

Route::post('/v1/transfers', SendTransfer::class, 201)
    ->accepts(SignedRequests::class)
    ->header('X-Reference', 'reference');
Route::get('/v1/transfers', TransferQueries::class, 'listTransfers')->accepts(SignedRequests::class);
Route::get('/v1/transfers/{transferId}', TransferQueries::class, 'getTransfer')->accepts(SignedRequests::class);
