<?php

declare(strict_types=1);

namespace Witness\Invoices\Application;

use Orbel\Application\View;
use Orbel\Domain\ListOf;
use Witness\Invoices\Domain\InvoiceId;

final readonly class InvoiceView extends View
{
    /** @param list<InstallmentView> $installments */
    public function __construct(
        public InvoiceId $id,
        #[ListOf(InstallmentView::class)]
        public array $installments,
        public bool $isPaid,
        public int $version,
    ) {}
}
