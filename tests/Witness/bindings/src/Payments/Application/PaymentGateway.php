<?php

declare(strict_types=1);

namespace Exchange\Payments\Application;

interface PaymentGateway
{
    public function name(): string;
}
