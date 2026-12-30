<?php

declare(strict_types=1);

namespace Witness\Invoices\Domain;

use DateTimeImmutable;
use Witness\Invoices\Domain\Errors\InstallmentAlreadyPaid;
use Witness\Invoices\Domain\Errors\InstallmentEmpty;

final readonly class Installment
{
    public function __construct(
        public InstallmentId $id,
        public int $amount,
        public ?DateTimeImmutable $paidAt = null,
    ) {
        InstallmentEmpty::when($this->amount < 1);
    }

    public static function of(int $amount): self
    {
        return new self(InstallmentId::new(), $amount);
    }

    public function pay(DateTimeImmutable $now): self
    {
        InstallmentAlreadyPaid::when($this->paidAt !== null);

        return clone($this, ['paidAt' => $now]);
    }
}
