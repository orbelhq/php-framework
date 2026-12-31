<?php

declare(strict_types=1);

namespace App\Invoices\Infrastructure;

use App\Invoices\Domain\Invoice;
use App\Invoices\Domain\InvoiceId;
use App\Invoices\Domain\InvoiceRepository;
use Orbel\Persistence\Database;
use Override;

final readonly class SqlInvoiceRepository implements InvoiceRepository
{
    public function __construct(private Database $database) {}

    #[Override]
    public function getAny(InvoiceId $id): Invoice
    {
        return $this->database->get(Invoice::class, 'FROM invoices WHERE id = ?', $id);
    }

    #[Override]
    public function save(Invoice $invoice): void
    {
        $this->database->save('invoices', $invoice);
    }
}
