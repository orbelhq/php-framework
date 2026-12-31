<?php

declare(strict_types=1);

namespace App\Invoices\Domain;

use App\Invoices\Domain\Errors\InstallmentNotFound;
use App\Invoices\Domain\Errors\InvoiceEmpty;
use DateTimeImmutable;
use Orbel\Domain\AggregateRoot;
use Orbel\Domain\ListOf;

final class Invoice extends AggregateRoot
{
    /** @param list<Installment> $installments */
    private function __construct(
        public readonly InvoiceId $id,
        #[ListOf(Installment::class)]
        public private(set) array $installments,
        public private(set) bool $isPaid,
    ) {}

    /** @param list<Installment> $installments */
    public static function issue(InvoiceId $id, array $installments): self
    {
        InvoiceEmpty::when($installments === []);

        return new self($id, $installments, isPaid: false);
    }

    public function payInstallment(InstallmentId $id, DateTimeImmutable $now): void
    {
        $this->replace($this->installment($id)->pay($now));
    }

    public function recordPayment(InstallmentId $id, Money $paid, DateTimeImmutable $now): void
    {
        $this->replace($this->installment($id)->recordPayment($paid, $now));
    }

    private function installment(InstallmentId $id): Installment
    {
        $isIt = static fn(Installment $one): bool => $one->id->value === $id->value;
        $installment = array_find($this->installments, $isIt);
        InstallmentNotFound::when($installment === null);

        return $installment;
    }

    private function replace(Installment $changed): void
    {
        $change = static fn(Installment $one): Installment => $one->id->value === $changed->id->value ? $changed : $one;
        $this->installments = array_map($change, $this->installments);
        $this->isPaid = array_all($this->installments, static fn(Installment $one): bool => $one->paidAt !== null);
    }
}
