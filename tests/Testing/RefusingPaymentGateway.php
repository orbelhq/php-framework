<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Bookshop\Orders\Domain\Errors\PaymentRefused;
use Bookshop\Orders\Domain\PaymentGateway;
use Override;

final readonly class RefusingPaymentGateway implements PaymentGateway
{
    #[Override]
    public function pay(string $title): void
    {
        PaymentRefused::when($title === 'Emma');
    }
}
