<?php

declare(strict_types=1);

namespace App\Invoices\Application;

use App\Invoices\Domain\InstallmentId;
use App\Invoices\Domain\Money;
use DateTimeImmutable;
use Orbel\Application\View;

final readonly class InstallmentView extends View
{
    public function __construct(
        public InstallmentId $id,
        public Money $due,
        public ?DateTimeImmutable $paidAt,
    ) {}
}
