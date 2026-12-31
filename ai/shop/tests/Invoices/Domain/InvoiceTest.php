<?php

declare(strict_types=1);

namespace App\Tests\Invoices\Domain;

use App\Invoices\Domain\Errors\InstallmentAlreadyPaid;
use App\Invoices\Domain\Errors\InstallmentNotFound;
use App\Invoices\Domain\Errors\InstallmentWrongAmount;
use App\Invoices\Domain\Errors\InvoiceEmpty;
use App\Invoices\Domain\Errors\InvoiceInvalidAmount;
use App\Invoices\Domain\Errors\InvoiceInvalidCurrency;
use App\Invoices\Domain\Installment;
use App\Invoices\Domain\InstallmentId;
use App\Invoices\Domain\Invoice;
use App\Invoices\Domain\InvoiceId;
use App\Invoices\Domain\Money;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class InvoiceTest extends TestCase
{
    public function testInvoiceEmptyAccepts(): void
    {
        self::assertCount(1, self::invoice('a')->installments);
    }

    public function testInvoiceEmptyRejects(): void
    {
        $this->expectException(InvoiceEmpty::class);
        self::invoice();
    }

    public function testAnInvoiceIsPaidWithItsLastInstallment(): void
    {
        $invoice = self::invoice('a', 'b');
        self::pay($invoice, 'b');
        self::assertFalse($invoice->isPaid);
        self::pay($invoice, 'a');
        self::assertTrue($invoice->isPaid);
    }

    public function testInstallmentAlreadyPaidAccepts(): void
    {
        $invoice = self::invoice('a', 'b');
        self::pay($invoice, 'a');
        self::pay($invoice, 'b');
        self::assertNotNull($invoice->installments[1]->paidAt);
    }

    public function testInstallmentAlreadyPaidRejects(): void
    {
        $invoice = self::invoice('a', 'b');
        self::pay($invoice, 'a');
        $this->expectException(InstallmentAlreadyPaid::class);
        self::pay($invoice, 'a');
    }

    public function testInstallmentWrongAmountAccepts(): void
    {
        $invoice = self::invoice('a');
        self::recordPayment($invoice, new Money(100, 'EUR'));

        self::assertTrue($invoice->isPaid);
    }

    public function testInstallmentWrongAmountRejectsAnotherAmount(): void
    {
        $this->expectException(InstallmentWrongAmount::class);
        self::recordPayment(self::invoice('a'), new Money(99, 'EUR'));
    }

    public function testInstallmentWrongAmountRejectsAnotherCurrency(): void
    {
        $this->expectException(InstallmentWrongAmount::class);
        self::recordPayment(self::invoice('a'), new Money(100, 'USD'));
    }

    public function testAPaymentThatIsToldTwiceChangesNothing(): void
    {
        $invoice = self::invoice('a');
        self::recordPayment($invoice, new Money(100, 'EUR'));
        $paidAt = $invoice->installments[0]->paidAt;

        self::recordPayment($invoice, new Money(100, 'EUR'), '2030-01-02');

        self::assertSame($paidAt, $invoice->installments[0]->paidAt);
    }

    public function testInstallmentNotFoundAccepts(): void
    {
        $invoice = self::invoice('a');
        self::pay($invoice, 'a');
        self::assertNotNull($invoice->installments[0]->paidAt);
    }

    public function testInstallmentNotFoundRejects(): void
    {
        $this->expectException(InstallmentNotFound::class);
        self::pay(self::invoice('a'), 'z');
    }

    public function testInvoiceInvalidAmountAccepts(): void
    {
        self::assertSame(10_000_000_000, new Money(10_000_000_000, 'EUR')->amount);
    }

    public function testInvoiceInvalidAmountRejects(): void
    {
        $this->expectException(InvoiceInvalidAmount::class);
        new Money(10_000_000_001, 'EUR');
    }

    public function testInvoiceInvalidCurrencyAccepts(): void
    {
        self::assertSame('XOF', new Money(100, 'XOF')->currency);
    }

    public function testInvoiceInvalidCurrencyRejects(): void
    {
        $this->expectException(InvoiceInvalidCurrency::class);
        new Money(100, 'eur');
    }

    private static function invoice(string ...$ids): Invoice
    {
        $due = new Money(100, 'EUR');
        $installment = static fn(string $id): Installment => new Installment(new InstallmentId($id), $due);

        return Invoice::issue(new InvoiceId('1'), array_map($installment, array_values($ids)));
    }

    private static function recordPayment(Invoice $invoice, Money $paid, string $day = '2030-01-01'): void
    {
        $invoice->recordPayment(new InstallmentId('a'), $paid, new DateTimeImmutable($day));
    }

    private static function pay(Invoice $invoice, string $id): void
    {
        $invoice->payInstallment(new InstallmentId($id), new DateTimeImmutable('2030-01-01'));
    }
}
