<?php

declare(strict_types=1);

namespace App\Invoices\Application;

use App\Invoices\Domain\Money;
use Orbel\Domain\ListOf;
use Orbel\Validation\Length;

final class IssueInvoiceInput
{
    /** @var list<Money> */
    #[ListOf(Money::class)]
    #[Length(1, 12)]
    public array $amounts;
}
