<?php

declare(strict_types=1);

namespace App\Invoices\Application;

use App\Invoices\Domain\InstallmentId;
use App\Invoices\Domain\InvoiceId;
use App\Invoices\Domain\Money;

final class RecordPaymentInput
{
    public InvoiceId $invoiceId;

    public InstallmentId $installmentId;

    public Money $paid;
}
