<?php

declare(strict_types=1);

namespace Energy\Invoices\Infrastructure;

use Energy\Invoices\Domain\Invoice;
use Energy\Invoices\Domain\InvoiceId;
use Energy\Invoices\Domain\InvoiceRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlInvoiceRepository implements InvoiceRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function get(InvoiceId $id): Invoice
    {
        return $this->database->get(Invoice::class, 'FROM invoices WHERE id = ?', $id);
    }

    #[Override]
    public function save(Invoice $invoice): void
    {
        $this->database->save('invoices', $invoice);
    }
}
