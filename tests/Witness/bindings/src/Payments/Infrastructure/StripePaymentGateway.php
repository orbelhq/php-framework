<?php

declare(strict_types=1);

namespace Exchange\Payments\Infrastructure;

use Exchange\Payments\Application\PaymentGateway;
use Orbel\Config\Settings;
use Override;

final readonly class StripePaymentGateway implements PaymentGateway
{
    public function __construct(Settings $settings)
    {
        $settings->text('STRIPE_KEY');
    }

    #[Override]
    public function name(): string
    {
        return 'stripe';
    }
}
