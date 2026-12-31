<?php

declare(strict_types=1);

namespace App\Invoices\Domain;

use App\Invoices\Domain\Errors\InstallmentAlreadyPaid;
use App\Invoices\Domain\Errors\InstallmentWrongAmount;
use DateTimeImmutable;

final readonly class Installment
{
    public function __construct(
        public InstallmentId $id,
        public Money $due,
        public ?DateTimeImmutable $paidAt = null,
    ) {}

    public function pay(DateTimeImmutable $now): self
    {
        InstallmentAlreadyPaid::when($this->paidAt !== null);

        return clone($this, ['paidAt' => $now]);
    }

    /** The bank can tell the same payment twice. */
    public function recordPayment(Money $paid, DateTimeImmutable $now): self
    {
        InstallmentWrongAmount::when($paid->amount !== $this->due->amount || $paid->currency !== $this->due->currency);

        return $this->paidAt === null ? $this->pay($now) : $this;
    }
}
