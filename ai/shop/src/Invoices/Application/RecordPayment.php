<?php

declare(strict_types=1);

namespace App\Invoices\Application;

use App\Invoices\Domain\InvoiceRepository;
use Orbel\Application\Caller;

final readonly class RecordPayment
{
    public function __construct(private InvoiceRepository $invoices) {}

    public function run(Caller $caller, RecordPaymentInput $input): void
    {
        $invoice = $this->invoices->getAny($input->invoiceId);
        $invoice->recordPayment($input->installmentId, $input->paid, $caller->now);
        $this->invoices->save($invoice);
    }
}
