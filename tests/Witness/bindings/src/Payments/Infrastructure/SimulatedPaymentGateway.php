<?php

declare(strict_types=1);

namespace Exchange\Payments\Infrastructure;

use Exchange\Payments\Application\PaymentGateway;
use Override;

final readonly class SimulatedPaymentGateway implements PaymentGateway
{
    #[Override]
    public function name(): string
    {
        return 'simulated';
    }
}
