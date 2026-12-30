<?php

declare(strict_types=1);

use Orbel\Routing\Route;
use Witness\Invoices\Application\InvoiceQueries;
use Witness\Invoices\Application\IssueInvoice;
use Witness\Invoices\Application\PayInstallment;
use Witness\Invoices\Application\RemindInstallment;
use Witness\Invoices\Application\RescheduleInvoice;

Route::post('/v1/invoices', IssueInvoice::class, 201)->public()->etag('version');
Route::get('/v1/invoices/{invoiceId}', InvoiceQueries::class, 'getInvoice')->public()->etag('version');
Route::post('/v1/invoices/{invoiceId}/reschedule', RescheduleInvoice::class)->public()->etag('version');
Route::post('/v1/invoices/{invoiceId}/installments/{installmentId}/pay', PayInstallment::class)
    ->public()
    ->etag('version');
Route::post('/v1/invoices/{invoiceId}/installments/{installmentId}/reminders', RemindInstallment::class, 204)
    ->public();
