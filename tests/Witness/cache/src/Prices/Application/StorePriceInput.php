<?php

declare(strict_types=1);

namespace Pricing\Prices\Application;

use Orbel\Validation\Between;

final class StorePriceInput
{
    #[Between(0, 1_000_000)]
    public int $amount;
}
