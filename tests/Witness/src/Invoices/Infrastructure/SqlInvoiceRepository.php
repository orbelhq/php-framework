<?php

declare(strict_types=1);

namespace Witness\Invoices\Infrastructure;

use Orbel\Persistence\Database;
use Override;
use Witness\Invoices\Domain\Invoice;
use Witness\Invoices\Domain\InvoiceId;
use Witness\Invoices\Domain\InvoiceRepository;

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
