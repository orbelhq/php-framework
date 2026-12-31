<?php

declare(strict_types=1);

namespace Energy\Invoices\Application;

use Energy\Invoices\Domain\Invoice;
use Energy\Invoices\Domain\InvoiceId;
use Energy\Invoices\Domain\InvoiceRepository;
use Orbel\Application\Caller;

final readonly class WriteInvoice
{
    public function __construct(private InvoiceRepository $invoices) {}

    public function run(Caller $caller, WriteInvoiceInput $input): InvoiceView
    {
        $invoice = Invoice::write(InvoiceId::new(), $input->isBlocked, $input->isCancelled);
        $this->invoices->save($invoice);

        return InvoiceView::of($invoice);
    }
}
