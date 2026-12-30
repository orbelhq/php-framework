<?php

declare(strict_types=1);

namespace Energy\Invoices\Application;

final class WriteInvoiceInput
{
    public bool $isBlocked = false;

    public bool $isCancelled = false;
}
