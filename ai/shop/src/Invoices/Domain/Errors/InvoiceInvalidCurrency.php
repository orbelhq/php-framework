<?php

declare(strict_types=1);

namespace App\Invoices\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class InvoiceInvalidCurrency extends Invalid
{
    #[Override]
    protected $message = 'A currency has three capital letters.';
}
