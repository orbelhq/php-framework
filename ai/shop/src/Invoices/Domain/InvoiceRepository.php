<?php

declare(strict_types=1);

namespace App\Invoices\Domain;

interface InvoiceRepository
{
    public function getAny(InvoiceId $id): Invoice;

    public function save(Invoice $invoice): void;
}
