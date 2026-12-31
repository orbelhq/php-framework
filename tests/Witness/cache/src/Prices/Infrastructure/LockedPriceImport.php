<?php

declare(strict_types=1);

namespace Pricing\Prices\Infrastructure;

use Orbel\Lock\Lock;
use Override;
use Pricing\Prices\Application\PriceImport;

final readonly class LockedPriceImport implements PriceImport
{
    #[Override]
    public function runAlone(int $seconds): void
    {
        Lock::alone('price-import', '4 seconds', static fn(): int => sleep($seconds));
    }
}
