<?php

declare(strict_types=1);

use Exchange\Payments\Application\ExchangeRates;
use Exchange\Payments\Application\PaymentGateway;
use Exchange\Payments\Infrastructure\CachedExchangeRates;
use Exchange\Payments\Infrastructure\SimulatedPaymentGateway;
use Exchange\Payments\Infrastructure\StripePaymentGateway;
use Orbel\Composition\Bind;

Bind::interface(ExchangeRates::class)->to(CachedExchangeRates::class);

Bind::interface(PaymentGateway::class)->bySetting('PAYMENT_GATEWAY', [
    'stripe' => StripePaymentGateway::class,
    'simulated' => SimulatedPaymentGateway::class,
]);
