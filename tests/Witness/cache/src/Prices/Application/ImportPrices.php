<?php

declare(strict_types=1);

namespace Pricing\Prices\Application;

use Orbel\Application\Caller;
use Orbel\Lock\Lock;

final readonly class ImportPrices
{
    public function run(Caller $caller, ImportPricesInput $input): void
    {
        Lock::alone('price-import', '4 seconds', static fn(): int => sleep($input->seconds));
    }
}
