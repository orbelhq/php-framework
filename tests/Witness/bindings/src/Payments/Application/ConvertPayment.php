<?php

declare(strict_types=1);

namespace Exchange\Payments\Application;

use Orbel\Application\Caller;

final readonly class ConvertPayment
{
    public function __construct(private PaymentGateway $payments, private ExchangeRates $rates) {}

    public function run(Caller $caller): ServicesView
    {
        return new ServicesView($this->payments->name(), $this->rates->name());
    }
}
