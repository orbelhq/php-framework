<?php

declare(strict_types=1);

namespace Witness\Invoices\Domain;

use Orbel\Domain\AggregateRoot;

final class Reminder extends AggregateRoot
{
    public function __construct(public readonly ReminderId $id, public readonly InstallmentId $installmentId) {}
}
