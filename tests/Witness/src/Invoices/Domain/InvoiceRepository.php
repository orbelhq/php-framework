<?php

declare(strict_types=1);

namespace Witness\Invoices\Domain;

interface InvoiceRepository
{
    public function get(InvoiceId $id): Invoice;

    public function save(Invoice $invoice): void;
}
