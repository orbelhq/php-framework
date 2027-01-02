<?php

declare(strict_types=1);

namespace Exchange\Payments\Infrastructure;

use Exchange\Payments\Application\ExchangeRates;
use Override;

final readonly class HttpExchangeRates implements ExchangeRates
{
    #[Override]
    public function name(): string
    {
        return 'http';
    }
}
