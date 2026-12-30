<?php

declare(strict_types=1);

namespace Pricing\Prices\Application;

use Orbel\Validation\Between;

final class ImportPricesInput
{
    #[Between(0, 10)]
    public int $seconds;
}
