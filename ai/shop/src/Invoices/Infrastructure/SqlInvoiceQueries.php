<?php

declare(strict_types=1);

namespace App\Invoices\Infrastructure;

use App\Invoices\Application\InvoiceQueries;
use App\Invoices\Application\InvoiceView;
use App\Invoices\Domain\InvoiceId;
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
}
