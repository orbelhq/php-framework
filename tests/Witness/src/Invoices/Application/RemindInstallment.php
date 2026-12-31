<?php

declare(strict_types=1);

namespace Witness\Invoices\Application;

use Orbel\Application\Caller;
use Witness\Invoices\Domain\InstallmentId;
use Witness\Invoices\Domain\InvoiceId;
use Witness\Invoices\Domain\InvoiceRepository;
use Witness\Invoices\Domain\ReminderId;
use Witness\Invoices\Domain\ReminderRepository;

final readonly class RemindInstallment
{
    public function __construct(private InvoiceRepository $invoices, private ReminderRepository $reminders) {}

    public function run(Caller $caller, InvoiceId $invoiceId, InstallmentId $installmentId): void
    {
        $invoice = $this->invoices->get($invoiceId);
        $this->reminders->save($invoice->remind(ReminderId::new(), $installmentId));
    }
}
