<?php

declare(strict_types=1);

namespace App\Invoices\Domain;

use App\Invoices\Domain\Errors\InvoiceInvalidAmount;
use App\Invoices\Domain\Errors\InvoiceInvalidCurrency;
use Orbel\Domain\ValueObject;

/** The amount is in the smallest unit of its currency, such as cents. */
final readonly class Money extends ValueObject
{
    public function __construct(public int $amount, public string $currency)
    {
        InvoiceInvalidCurrency::when(preg_match('/\A[A-Z]{3}\z/', $currency) !== 1);
        InvoiceInvalidAmount::when($amount < 0 || $amount > 10_000_000_000);
    }
}
