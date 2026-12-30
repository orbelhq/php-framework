<?php

declare(strict_types=1);

namespace Witness\Invoices\Application;

use Orbel\Validation\Between;
use Witness\Invoices\Domain\InstallmentId;

final class PayInstallmentInput
{
    public InstallmentId $installmentId;
    #[Between(0, 10)]
    public int $seconds = 0;
}
