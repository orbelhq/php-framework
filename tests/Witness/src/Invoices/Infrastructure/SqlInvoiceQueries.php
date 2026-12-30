<?php

declare(strict_types=1);

namespace Witness\Invoices\Infrastructure;

use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;
use Witness\Invoices\Application\InvoiceQueries;
use Witness\Invoices\Application\InvoiceView;
use Witness\Invoices\Domain\InvoiceId;

final readonly class SqlInvoiceQueries implements InvoiceQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getInvoice(Caller $caller, InvoiceId $invoiceId): InvoiceView
    {
        return $this->reads->get(InvoiceView::class, 'FROM invoices WHERE id = ?', $invoiceId);
    }
}
