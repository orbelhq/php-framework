<?php

declare(strict_types=1);

namespace Witness\Invoices\Application;

use Orbel\Application\Caller;
use Witness\Invoices\Domain\InvoiceId;
use Witness\Invoices\Domain\InvoiceRepository;

final readonly class PayInstallment
{
    public function __construct(private InvoiceRepository $invoices) {}

    public function run(Caller $caller, InvoiceId $invoiceId, PayInstallmentInput $input): InvoiceView
    {
        $invoice = $this->invoices->get($invoiceId);
        sleep($input->seconds);
        $invoice->payInstallment($input->installmentId, $caller->now);
        $this->invoices->save($invoice);

        return InvoiceView::of($invoice);
    }
}
