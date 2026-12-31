<?php

declare(strict_types=1);

namespace App\Invoices\Application;

use App\Invoices\Domain\InstallmentId;
use App\Invoices\Domain\InvoiceId;
use App\Invoices\Domain\InvoiceRepository;
use Orbel\Application\Caller;

final readonly class PayInstallment
{
    public function __construct(private InvoiceRepository $invoices) {}

    public function run(Caller $caller, InvoiceId $invoiceId, InstallmentId $installmentId): InvoiceView
    {
        $invoice = $this->invoices->getAny($invoiceId);
        $invoice->payInstallment($installmentId, $caller->now);
        $this->invoices->save($invoice);

        return InvoiceView::of($invoice);
    }
}
