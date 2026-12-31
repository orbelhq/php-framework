<?php

declare(strict_types=1);

namespace App\Invoices\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class InvoiceEmpty extends Invalid
{
    #[Override]
    protected $message = 'An invoice has at least one installment.';
}
