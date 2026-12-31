<?php

declare(strict_types=1);

use Market\Orders\Application\ConfirmOrder;
use Market\Orders\Application\MarkOrderPaid;
use Market\Orders\Application\OrderQueries;
use Market\Orders\Application\PlaceOrder;
use Market\Orders\Infrastructure\BankSignature;
use Orbel\Http\Webhooks\Webhook;
use Orbel\Routing\Route;

Route::post('/v1/orders', PlaceOrder::class, 201)->public();
Route::get('/v1/orders/{orderId}', OrderQueries::class, 'getOrder')->public();
Route::post('/v1/orders/{orderId}/confirm', ConfirmOrder::class, 204)->public();

Webhook::receive('/v1/webhooks/cards', 'CARD_WEBHOOK_SECRET')->on('payment.succeeded', MarkOrderPaid::class);
Webhook::receive('/v1/webhooks/wallets', 'WALLET_WEBHOOK_SECRET')->on('payment.succeeded', MarkOrderPaid::class);
Webhook::receive('/v1/webhooks/bank', 'BANK_WEBHOOK_SECRET')
    ->signedBy(BankSignature::class)
    ->on('payment.succeeded', MarkOrderPaid::class);
