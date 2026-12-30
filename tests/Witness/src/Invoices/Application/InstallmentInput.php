<?php

declare(strict_types=1);

namespace Witness\Invoices\Application;

use Orbel\Validation\Between;

final class InstallmentInput
{
    #[Between(1, 1_000_000)]
    public int $amount;
}
