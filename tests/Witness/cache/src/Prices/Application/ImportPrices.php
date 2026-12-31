<?php

declare(strict_types=1);

namespace Pricing\Prices\Application;

use Orbel\Application\Caller;

final readonly class ImportPrices
{
    public function __construct(private PriceImport $import) {}

    public function run(Caller $caller, ImportPricesInput $input): void
    {
        $this->import->runAlone($input->seconds);
    }
}
