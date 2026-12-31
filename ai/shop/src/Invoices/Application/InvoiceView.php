<?php

declare(strict_types=1);

namespace App\Invoices\Application;

use App\Invoices\Domain\InvoiceId;
use Orbel\Application\View;
use Orbel\Domain\ListOf;

final readonly class InvoiceView extends View
{
    /** @param list<InstallmentView> $installments */
    public function __construct(
        public InvoiceId $id,
        #[ListOf(InstallmentView::class)]
        public array $installments,
        public bool $isPaid,
    ) {}
}
