<?php

declare(strict_types=1);

namespace Energy\Invoices\Application;

use Energy\Invoices\Domain\InvoiceId;
use Energy\Invoices\Domain\InvoiceRepository;
use Orbel\Application\Caller;

final readonly class UnblockInvoice
{
    public function __construct(private InvoiceRepository $invoices) {}

    public function run(Caller $caller, InvoiceId $invoiceId): void
    {
        $invoice = $this->invoices->get($invoiceId);
        $invoice->unblock();
        $this->invoices->save($invoice);
    }
}
