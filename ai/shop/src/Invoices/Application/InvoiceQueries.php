<?php

declare(strict_types=1);

namespace App\Invoices\Application;

use App\Invoices\Domain\InvoiceId;
use Orbel\Application\Caller;

interface InvoiceQueries
{
    public function getInvoice(Caller $caller, InvoiceId $invoiceId): InvoiceView;
}
