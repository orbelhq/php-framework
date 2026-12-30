<?php

declare(strict_types=1);

namespace Energy\Invoices\Infrastructure;

use Energy\Invoices\Application\InvoiceQueries;
use Energy\Invoices\Application\InvoiceView;
use Energy\Invoices\Domain\InvoiceId;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlInvoiceQueries implements InvoiceQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getInvoice(Caller $caller, InvoiceId $invoiceId): InvoiceView
    {
        return $this->reads->get(InvoiceView::class, 'FROM invoices WHERE id = ?', $invoiceId);
    }

    #[Override]
    public function listInvoicesWithoutReminder(Caller $caller): array
    {
        return $this->reads->ids(InvoiceId::class, 'FROM invoices WHERE reminder_count = 0');
    }
}
