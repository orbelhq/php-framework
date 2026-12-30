<?php

declare(strict_types=1);

namespace Energy\Invoices\Application;

use Energy\Invoices\Domain\InvoiceId;
use Orbel\Application\View;

final readonly class InvoiceView extends View
{
    public function __construct(public InvoiceId $id, public int $reminderCount) {}
}
