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
    public static function issue(array $installments): self
    {
        return new self(InvoiceId::new(), $installments, false);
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

    public function reschedule(int $amount): void
    {
        $others = array_reverse(array_slice($this->installments, 1));
        $this->installments = [...$others, Installment::of($amount)];
        $this->isPaid = false;
    }

    public function remind(InstallmentId $id): Reminder
    {
        $this->refuseUnknown($id);

        return new Reminder(ReminderId::new(), $id);
    }

    private function refuseUnknown(InstallmentId $id): void
    {
        $isThisOne = static fn(Installment $one): bool => $one->id->value === $id->value;
        InstallmentNotFound::when(!array_any($this->installments, $isThisOne));
    }
}
