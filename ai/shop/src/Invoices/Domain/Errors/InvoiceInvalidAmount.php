<?php

declare(strict_types=1);

namespace App\Invoices\Domain\Errors;

use Orbel\Domain\Error\Invalid;
use Override;

final class InvoiceInvalidAmount extends Invalid
{
    #[Override]
    protected $message = 'An amount is between 0 and 10 billion.';
}
