<?php

declare(strict_types=1);

namespace Witness\Invoices\Application;

use Orbel\Application\Caller;
use Witness\Invoices\Domain\Installment;
use Witness\Invoices\Domain\Invoice;
use Witness\Invoices\Domain\InvoiceRepository;

final readonly class IssueInvoice
{
    public function __construct(private InvoiceRepository $invoices) {}

    public function run(Caller $caller, IssueInvoiceInput $input): InvoiceView
    {
        $invoice = Invoice::issue(array_map(
            static fn(InstallmentInput $one): Installment => Installment::of($one->amount),
            $input->installments,
        ));
        $this->invoices->save($invoice);

        return InvoiceView::of($invoice);
    }
}
