<?php

declare(strict_types=1);

namespace Exchange\Payments\Infrastructure;

use Exchange\Payments\Application\ExchangeRates;
use Override;

final readonly class CachedExchangeRates implements ExchangeRates
{
    public function __construct(private HttpExchangeRates $rates) {}

    #[Override]
    public function name(): string
    {
        return "cached {$this->rates->name()}";
    }
}
