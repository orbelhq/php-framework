<?php

declare(strict_types=1);

namespace Witness\Invoices\Domain;

use DateTimeImmutable;
use Orbel\Domain\AggregateRoot;
use Orbel\Domain\ListOf;
use Witness\Invoices\Domain\Errors\InstallmentNotFound;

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
        return new self($id, $installments, false);
    }

    public function payInstallment(InstallmentId $id, DateTimeImmutable $now): void
    {
        $this->refuseUnknown($id);
        $this->installments = array_map(
            static fn(Installment $one): Installment => $one->id->value === $id->value ? $one->pay($now) : $one,
            $this->installments,
        );
        $this->isPaid = array_all($this->installments, static fn(Installment $one): bool => $one->paidAt !== null);
    }

    public function reschedule(Installment $last): void
    {
        $others = array_reverse(array_slice($this->installments, 1));
        $this->installments = [...$others, $last];
        $this->isPaid = false;
    }

    public function remind(ReminderId $id, InstallmentId $installmentId): Reminder
    {
        $this->refuseUnknown($installmentId);

        return new Reminder($id, $installmentId);
    }

    private function refuseUnknown(InstallmentId $id): void
    {
        $isThisOne = static fn(Installment $one): bool => $one->id->value === $id->value;
        InstallmentNotFound::when(!array_any($this->installments, $isThisOne));
    }
}
