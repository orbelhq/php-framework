<?php

declare(strict_types=1);

namespace Energy\Invoices\Application;

use Energy\Invoices\Domain\InvoiceId;
use Orbel\Application\Caller;
use Orbel\Domain\ListOf;

interface InvoiceQueries
{
    public function getInvoice(Caller $caller, InvoiceId $invoiceId): InvoiceView;

    /** @return list<InvoiceId> */
    #[ListOf(InvoiceId::class)]
    public function listInvoicesWithoutReminder(Caller $caller): array;
}
