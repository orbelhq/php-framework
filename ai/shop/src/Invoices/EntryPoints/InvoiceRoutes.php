<?php

declare(strict_types=1);

use App\Invoices\Application\InvoiceQueries;
use App\Invoices\Application\IssueInvoice;
use App\Invoices\Application\PayInstallment;
use App\Invoices\Application\RecordPayment;
use App\Invoices\Infrastructure\BankSignature;
use App\Users\Application\TeamOnly;
use Orbel\Http\Webhooks\Webhook;
use Orbel\Routing\Route;

Route::post('/v1/invoices', IssueInvoice::class, 201)->guard(TeamOnly::class);
Route::get('/v1/invoices/{invoiceId}', InvoiceQueries::class, 'getInvoice')->guard(TeamOnly::class);
Route::post('/v1/invoices/{invoiceId}/installments/{installmentId}/pay', PayInstallment::class)
    ->guard(TeamOnly::class);

Webhook::receive('/v1/webhooks/payments', 'PAYMENT_WEBHOOK_SECRET')
    ->on('payment.succeeded', RecordPayment::class);
Webhook::receive('/v1/webhooks/bank', 'BANK_WEBHOOK_SECRET')
    ->signedBy(BankSignature::class)
    ->on('transfer.received', RecordPayment::class);
