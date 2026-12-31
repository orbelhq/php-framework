<?php

declare(strict_types=1);

use App\Receipts\Application\ReceiptQueries;
use App\Users\Application\TeamOnly;
use Orbel\Routing\Route;

Route::get('/v1/receipts/{receiptId}', ReceiptQueries::class, 'getReceipt')->guard(TeamOnly::class);
