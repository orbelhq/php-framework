<?php

declare(strict_types=1);

namespace App\Invoices\Application;

use App\Invoices\Domain\Installment;
use App\Invoices\Domain\InstallmentId;
use App\Invoices\Domain\Invoice;
use App\Invoices\Domain\InvoiceId;
use App\Invoices\Domain\InvoiceRepository;
use App\Invoices\Domain\Money;
use Orbel\Application\Caller;

final readonly class IssueInvoice
{
    public function __construct(private InvoiceRepository $invoices) {}

    public function run(Caller $caller, IssueInvoiceInput $input): InvoiceView
    {
        $installment = static fn(Money $due): Installment => new Installment(InstallmentId::new(), $due);
        $invoice = Invoice::issue(InvoiceId::new(), array_map($installment, $input->amounts));
        $this->invoices->save($invoice);

        return InvoiceView::of($invoice);
    }
}
