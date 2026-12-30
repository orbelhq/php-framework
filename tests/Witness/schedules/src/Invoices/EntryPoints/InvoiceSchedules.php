<?php

declare(strict_types=1);

use Energy\Invoices\Application\InvoiceQueries;
use Energy\Invoices\Application\RemindInvoice;
use Orbel\Jobs\Schedule;

Schedule::every('1 minute', RemindInvoice::class)->each(InvoiceQueries::class, 'listInvoicesWithoutReminder');
