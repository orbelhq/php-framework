<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Bookshop\Orders\Domain\PaymentGateway;
use Orbel\Http\Client\Http;
use Override;
use Throwable;

final readonly class ForgivingPaymentGateway implements PaymentGateway
{
    #[Override]
    public function pay(string $title): void
    {
        try {
            Http::post('https://bank.example.com/payments');
        } catch (Throwable) {
            return;
        }
    }
}
