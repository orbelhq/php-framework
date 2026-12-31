# Example

The receipts of a shop: written after each order, sent to a service, archived after one year.

- `src/Orders/Domain/Events/OrderPlaced.php`
- `src/Receipts/EntryPoints/ReceiptListeners.php`
- `src/Receipts/EntryPoints/ReceiptSchedules.php`
- `src/Receipts/Application/WriteReceipt.php`
- `src/Receipts/Application/SendReceipt.php`
- `src/Receipts/Application/ArchiveReceipt.php`
- `src/Receipts/Application/ReceiptGateway.php`
- `src/Receipts/Application/ReceiptQueries.php`
- `src/Receipts/Domain/Receipt.php`
- `src/Receipts/Domain/Events/ReceiptWritten.php`
- `src/Receipts/Domain/Errors/ReceiptTooRecent.php`
- `src/Receipts/Infrastructure/HttpReceiptGateway.php`
- `src/Receipts/Infrastructure/SqlReceiptQueries.php`
- `tests/Receipts/EntryPoints/ReceiptJobsTest.php`

## `src/Orders/Domain/Events/OrderPlaced.php`

```php
<?php

declare(strict_types=1);

namespace App\Orders\Domain\Events;

use App\Orders\Domain\OrderId;

final readonly class OrderPlaced
{
    public function __construct(public OrderId $orderId) {}
}
```

## `src/Receipts/EntryPoints/ReceiptListeners.php`

```php
<?php

declare(strict_types=1);

use App\Receipts\Application\SendReceipt;
use App\Receipts\Application\WriteReceipt;
use Orbel\Jobs\Listen;

Listen::to('OrderPlaced', WriteReceipt::class);
Listen::to('ReceiptWritten', SendReceipt::class)->outsideTransaction();
```

## `src/Receipts/EntryPoints/ReceiptSchedules.php`

```php
<?php

declare(strict_types=1);

use App\Receipts\Application\ArchiveReceipt;
use App\Receipts\Application\ReceiptQueries;
use Orbel\Jobs\Schedule;

Schedule::daily('03:00', ArchiveReceipt::class)->each(ReceiptQueries::class, 'listOldReceipts');
```

## `src/Receipts/Application/WriteReceipt.php`

```php
<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Domain\Receipt;
use App\Receipts\Domain\ReceiptId;
use App\Receipts\Domain\ReceiptRepository;
use Orbel\Application\Caller;

final readonly class WriteReceipt
{
    public function __construct(private ReceiptRepository $receipts) {}

    public function run(Caller $caller, ReceiptId $orderId): void
    {
        $this->receipts->save(Receipt::write($orderId, $caller->now));
    }
}
```

## `src/Receipts/Application/SendReceipt.php`

```php
<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Domain\ReceiptId;
use Orbel\Application\Caller;

final readonly class SendReceipt
{
    public function __construct(private ReceiptGateway $receipts) {}

    public function run(Caller $caller, ReceiptId $receiptId): void
    {
        $this->receipts->send($receiptId);
    }
}
```

## `src/Receipts/Application/ArchiveReceipt.php`

```php
<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Domain\ReceiptId;
use App\Receipts\Domain\ReceiptRepository;
use Orbel\Application\Caller;

final readonly class ArchiveReceipt
{
    public function __construct(private ReceiptRepository $receipts) {}

    public function run(Caller $caller, ReceiptId $receiptId): void
    {
        $receipt = $this->receipts->getAny($receiptId);
        $receipt->archive($caller->now);
        $this->receipts->save($receipt);
    }
}
```

## `src/Receipts/Application/ReceiptGateway.php`

```php
<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Domain\ReceiptId;

interface ReceiptGateway
{
    public function send(ReceiptId $receipt): void;
}
```

## `src/Receipts/Application/ReceiptQueries.php`

```php
<?php

declare(strict_types=1);

namespace App\Receipts\Application;

use App\Receipts\Domain\ReceiptId;
use Orbel\Application\Caller;
use Orbel\Domain\ListOf;

interface ReceiptQueries
{
    public function getReceipt(Caller $caller, ReceiptId $receiptId): ReceiptView;

    /** @return list<ReceiptId> */
    #[ListOf(ReceiptId::class)]
    public function listOldReceipts(Caller $caller): array;
}
```

## `src/Receipts/Domain/Receipt.php`

```php
<?php

declare(strict_types=1);

namespace App\Receipts\Domain;

use App\Receipts\Domain\Errors\ReceiptTooRecent;
use App\Receipts\Domain\Events\ReceiptWritten;
use DateTimeImmutable;
use Orbel\Domain\AggregateRoot;

final class Receipt extends AggregateRoot
{
    private function __construct(
        public readonly ReceiptId $id,
        public readonly DateTimeImmutable $writtenAt,
        public private(set) ?DateTimeImmutable $archivedAt,
    ) {}

    public static function write(ReceiptId $id, DateTimeImmutable $now): self
    {
        $receipt = new self($id, $now, null);
        $receipt->record(new ReceiptWritten($id));

        return $receipt;
    }

    public static function oldBefore(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->modify('-1 year');
    }

    public function archive(DateTimeImmutable $now): void
    {
        ReceiptTooRecent::when($this->writtenAt > self::oldBefore($now));
        $this->archivedAt ??= $now;
    }
}
```

## `src/Receipts/Domain/Events/ReceiptWritten.php`

```php
<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Events;

use App\Receipts\Domain\ReceiptId;

final readonly class ReceiptWritten
{
    public function __construct(public ReceiptId $receiptId) {}
}
```

## `src/Receipts/Domain/Errors/ReceiptTooRecent.php`

```php
<?php

declare(strict_types=1);

namespace App\Receipts\Domain\Errors;

use Orbel\Domain\Error\Conflict;
use Override;

final class ReceiptTooRecent extends Conflict
{
    #[Override]
    protected $message = 'A receipt is archived after one year.';
}
```

## `src/Receipts/Infrastructure/HttpReceiptGateway.php`

```php
<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure;

use App\Receipts\Application\ReceiptGateway;
use App\Receipts\Domain\ReceiptId;
use Orbel\Config\Settings;
use Orbel\Http\Client\Http;
use Override;

final readonly class HttpReceiptGateway implements ReceiptGateway
{
    private string $url;

    public function __construct(Settings $settings)
    {
        $this->url = $settings->text('RECEIPT_SERVICE_URL');
    }

    #[Override]
    public function send(ReceiptId $receipt): void
    {
        Http::post($this->url, ['receiptId' => $receipt->value]);
    }
}
```

## `src/Receipts/Infrastructure/SqlReceiptQueries.php`

```php
<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure;

use App\Receipts\Application\ReceiptQueries;
use App\Receipts\Application\ReceiptView;
use App\Receipts\Domain\Receipt;
use App\Receipts\Domain\ReceiptId;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlReceiptQueries implements ReceiptQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getReceipt(Caller $caller, ReceiptId $receiptId): ReceiptView
    {
        return $this->reads->get(ReceiptView::class, 'FROM receipts WHERE id = ?', $receiptId);
    }

    #[Override]
    public function listOldReceipts(Caller $caller): array
    {
        $sql = 'FROM receipts WHERE archived_at IS NULL AND written_at <= ?';

        return $this->reads->ids(ReceiptId::class, $sql, Receipt::oldBefore($caller->now));
    }
}
```

## `tests/Receipts/EntryPoints/ReceiptJobsTest.php`

```php
<?php

declare(strict_types=1);

namespace App\Tests\Receipts\EntryPoints;

use App\Users\Application\CreateUser;
use Orbel\Http\Client\Http;
use Orbel\Testing\TestAnswer;
use Orbel\Testing\TestProject;
use PHPUnit\Framework\TestCase;

final class ReceiptJobsTest extends TestCase
{
    private const array BOOK = ['name' => 'Book', 'price' => ['amount' => 12_00, 'currency' => 'EUR']];

    private TestProject $api;

    private string $tom;

    private string $order;

    protected function setUp(): void
    {
        $this->api = new TestProject();
        Http::fake();
        $this->tom = $this->api->run(CreateUser::class, email: 'tom@example.com', role: 'team')->id->value;
        $this->order = $this->placeAnOrder()->body['id'];
    }

    public function testAReceiptIsSentAfterEachOrder(): void
    {
        $this->api->runJobs();

        self::assertSame("{\"receiptId\":\"{$this->order}\"}", Http::sent()[0]->body);
    }

    public function testAServiceThatIsStoppedDoesNotBlockTheOrder(): void
    {
        Http::fake(503);

        self::assertSame(201, $this->placeAnOrder()->status);
    }

    public function testAReceiptIsArchivedAfterOneYear(): void
    {
        $this->api->runJobs();
        $this->api->advanceClock('360 days');
        $this->api->runJobs();
        self::assertNull($this->receipt()['archivedAt']);

        $this->api->advanceClock('10 days');
        $this->api->runJobs();
        self::assertNotNull($this->receipt()['archivedAt']);
    }

    public function testOnlyTheTeamSeesAReceipt(): void
    {
        $this->api->runJobs();

        self::assertSame(403, $this->api->as('ann')->get("/v1/receipts/{$this->order}")->status);
        self::assertSame($this->order, $this->receipt()['id']);
    }

    private function placeAnOrder(): TestAnswer
    {
        $book = $this->api->as($this->tom)->post('/v1/products', self::BOOK)->body['id'];

        return $this->api->as('ann')->post('/v1/orders', ['lines' => [['productId' => $book, 'quantity' => 1]]]);
    }

    /** @return array<mixed> */
    private function receipt(): array
    {
        return $this->api->as($this->tom)->get("/v1/receipts/{$this->order}")->body;
    }
}
```
