<?php

declare(strict_types=1);

namespace Witness\Invoices\Application;

use Orbel\Domain\ListOf;

final class IssueInvoiceInput
{
    /** @var list<InstallmentInput> */
    #[ListOf(InstallmentInput::class)]
    public array $installments;
}
