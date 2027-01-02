<?php

declare(strict_types=1);

namespace Exchange\Payments\Application;

interface ExchangeRates
{
    public function name(): string;
}
