<?php

declare(strict_types=1);

namespace Bookshop\Orders\Infrastructure;

use Bookshop\Orders\Domain\PaymentGateway;
use Orbel\Http\Client\Http;
use Override;

final readonly class HttpPaymentGateway implements PaymentGateway
{
    #[Override]
    public function pay(string $title): void
    {
        Http::post('https://bank.example.com/payments', ['reason' => $title]);
    }
}
