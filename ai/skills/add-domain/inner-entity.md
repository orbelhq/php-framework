# An entity inside another

An invoice is paid in several times. Each installment is followed: it has its own identifier, and its own state.

- `src/Invoices/Domain/Installment.php`
- `src/Invoices/Domain/Invoice.php`
- `src/Invoices/Domain/Errors/InstallmentAlreadyPaid.php`
- `src/Invoices/Domain/Errors/InstallmentNotFound.php`
- `src/Invoices/Domain/Errors/InstallmentWrongAmount.php`
- `src/Invoices/Application/PayInstallment.php`
- `src/Invoices/Application/RecordPayment.php`
- `src/Invoices/Application/RecordPaymentInput.php`
- `src/Invoices/Application/InstallmentView.php`
- `src/Invoices/Application/InvoiceView.php`
- `migrations/20261229_214500_create_invoices.sql`
- `tests/Invoices/Domain/InvoiceTest.php`

## `src/Invoices/Domain/Installment.php`

```php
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
```

## `src/Invoices/Domain/Invoice.php`

```php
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
```

## `src/Invoices/Domain/Errors/InstallmentAlreadyPaid.php`

```php
<?php

declare(strict_types=1);

namespace App\Invoices\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class InstallmentAlreadyPaid extends Conflict
{
    #[Override]
    protected $message = 'This installment is already paid.';
}
```

## `src/Invoices/Domain/Errors/InstallmentNotFound.php`

```php
<?php

declare(strict_types=1);

namespace App\Invoices\Domain\Errors;

use Orbel\Domain\Error\Missing;
use Override;

final class InstallmentNotFound extends Missing
{
    #[Override]
    protected $message = 'This installment does not exist.';
}
```

## `src/Invoices/Domain/Errors/InstallmentWrongAmount.php`

```php
<?php

declare(strict_types=1);

namespace App\Invoices\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class InstallmentWrongAmount extends Conflict
{
    #[Override]
    protected $message = 'The amount that was paid is not the one of this installment.';
}
```

## `src/Invoices/Application/PayInstallment.php`

```php
<?php

declare(strict_types=1);

namespace App\Invoices\Application;

use App\Invoices\Domain\InstallmentId;
use App\Invoices\Domain\InvoiceId;
use App\Invoices\Domain\InvoiceRepository;
use Orbel\Application\Caller;

final readonly class PayInstallment
{
    public function __construct(private InvoiceRepository $invoices) {}

    public function run(Caller $caller, InvoiceId $invoiceId, InstallmentId $installmentId): InvoiceView
    {
        $invoice = $this->invoices->getAny($invoiceId);
        $invoice->payInstallment($installmentId, $caller->now);
        $this->invoices->save($invoice);

        return InvoiceView::of($invoice);
    }
}
```

## `src/Invoices/Application/RecordPayment.php`

```php
<?php

declare(strict_types=1);

namespace App\Invoices\Application;

use App\Invoices\Domain\InvoiceRepository;
use Orbel\Application\Caller;

final readonly class RecordPayment
{
    public function __construct(private InvoiceRepository $invoices) {}

    public function run(Caller $caller, RecordPaymentInput $input): void
    {
        $invoice = $this->invoices->getAny($input->invoiceId);
        $invoice->recordPayment($input->installmentId, $input->paid, $caller->now);
        $this->invoices->save($invoice);
    }
}
```

## `src/Invoices/Application/RecordPaymentInput.php`

```php
<?php

declare(strict_types=1);

namespace App\Invoices\Application;

use App\Invoices\Domain\InstallmentId;
use App\Invoices\Domain\InvoiceId;
use App\Invoices\Domain\Money;

final class RecordPaymentInput
{
    public InvoiceId $invoiceId;

    public InstallmentId $installmentId;

    public Money $paid;
}
```

## `src/Invoices/Application/InstallmentView.php`

```php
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
```

## `src/Invoices/Application/InvoiceView.php`

```php
<?php

declare(strict_types=1);

namespace App\Invoices\Application;

use App\Invoices\Domain\InvoiceId;
use Orbel\Application\View;
use Orbel\Domain\ListOf;

final readonly class InvoiceView extends View
{
    /** @param list<InstallmentView> $installments */
    public function __construct(
        public InvoiceId $id,
        #[ListOf(InstallmentView::class)]
        public array $installments,
        public bool $isPaid,
    ) {}
}
```

## `migrations/20261229_214500_create_invoices.sql`

```sql
CREATE TABLE invoices (
  id VARCHAR(255) PRIMARY KEY,
  is_paid BOOLEAN NOT NULL,
  version BIGINT NOT NULL
);
CREATE TABLE invoice_installments (
  id VARCHAR(255) PRIMARY KEY,
  invoice_id VARCHAR(255) NOT NULL,
  position BIGINT NOT NULL,
  due_amount BIGINT NOT NULL,
  due_currency VARCHAR(3) NOT NULL,
  paid_at TIMESTAMPTZ(3),
  FOREIGN KEY (invoice_id) REFERENCES invoices (id)
);
CREATE INDEX invoice_installments_invoice ON invoice_installments (invoice_id, position);
```

## `tests/Invoices/Domain/InvoiceTest.php`

```php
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
```
