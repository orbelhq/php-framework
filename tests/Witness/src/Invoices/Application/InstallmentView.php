<?php

declare(strict_types=1);

namespace Witness\Invoices\Application;

use DateTimeImmutable;
use Orbel\Application\View;
use Witness\Invoices\Domain\InstallmentId;

final readonly class InstallmentView extends View
{
    public function __construct(public InstallmentId $id, public int $amount, public ?DateTimeImmutable $paidAt) {}
}
