<?php

declare(strict_types=1);

namespace Exchange\Payments\Infrastructure;

use Exchange\Payments\Application\ExchangeRates;
use LogicException;
use Orbel\Security\AccountPart;
use Override;

final readonly class TellerCards implements AccountPart
{
    public function __construct(private ExchangeRates $rates) {}

    #[Override]
    public function revokeAll(string $userId): void
    {
        throw new LogicException("{$this->rates->name()} keeps the cards of {$userId}.");
    }
}
