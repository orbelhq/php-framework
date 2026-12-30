<?php

declare(strict_types=1);

namespace Witness\Invoices\Application;

use Orbel\Application\Caller;
use Witness\Invoices\Domain\InvoiceId;

interface InvoiceQueries
{
    public function getInvoice(Caller $caller, InvoiceId $invoiceId): InvoiceView;
}
