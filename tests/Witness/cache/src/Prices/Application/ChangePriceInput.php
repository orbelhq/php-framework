<?php

declare(strict_types=1);

namespace Pricing\Prices\Application;

use Orbel\Validation\Between;

final class ChangePriceInput
{
    #[Between(0, 1_000_000)]
    public int $amount;

    #[Between(0, 10)]
    public int $seconds = 0;
}
