<?php

declare(strict_types=1);

use Energy\Invoices\Application\InvoiceQueries;
use Energy\Invoices\Application\UnblockInvoice;
use Energy\Invoices\Application\WriteInvoice;
use Orbel\Routing\Route;

Route::post('/v1/invoices', WriteInvoice::class, 201)->public();
Route::get('/v1/invoices/{invoiceId}', InvoiceQueries::class, 'getInvoice')->public();
Route::post('/v1/invoices/{invoiceId}/unblock', UnblockInvoice::class, 204)->public();
