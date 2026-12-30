<?php

declare(strict_types=1);

namespace Energy\Invoices\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class InvoiceCancelled extends Conflict
{
    #[Override]
    protected $message = 'This invoice is cancelled.';
}
