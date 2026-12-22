<?php

declare(strict_types=1);

namespace Shop\Orders;

use Shop\Billing\Invoice;

final class Uses
{
    public function names(object $bill): bool
    {
        new Invoice();
        Invoice::of($bill);
        return $bill instanceof Invoice;
    }
}
