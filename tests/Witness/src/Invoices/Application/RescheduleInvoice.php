<?php

declare(strict_types=1);

namespace Witness\Invoices\Application;

use Orbel\Application\Caller;
use Witness\Invoices\Domain\Installment;
use Witness\Invoices\Domain\InstallmentId;
use Witness\Invoices\Domain\InvoiceId;
use Witness\Invoices\Domain\InvoiceRepository;

final readonly class RescheduleInvoice
{
    public function __construct(private InvoiceRepository $invoices) {}

    public function run(Caller $caller, InvoiceId $invoiceId, RescheduleInvoiceInput $input): InvoiceView
    {
        $invoice = $this->invoices->get($invoiceId);
        $invoice->reschedule(new Installment(InstallmentId::new(), $input->amount));
        $this->invoices->save($invoice);

        return InvoiceView::of($invoice);
    }
}
