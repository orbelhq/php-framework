# Example

The order waits in a locker: its customer receives an e-mail and an SMS.

- `src/Pickups/Domain/Events/PickupPrepared.php`
- `src/Pickups/Application/PickupPreparedNotification.php`
- `src/Pickups/Application/Recipient.php`
- `src/Pickups/Application/PickupQueries.php`
- `src/Pickups/Infrastructure/SqlPickupQueries.php`
- `src/Pickups/EntryPoints/PickupListeners.php`
- `src/Notifications/Infrastructure/Channels.php`
- `src/Notifications/Infrastructure/OrangeSms.php`
- `tests/Pickups/EntryPoints/PickupListenersTest.php`

## `src/Pickups/Domain/Events/PickupPrepared.php`

```php
<?php

declare(strict_types=1);

namespace App\Pickups\Domain\Events;

use App\Pickups\Domain\PickupId;

final readonly class PickupPrepared
{
    public function __construct(public PickupId $pickupId) {}
}
```

## `src/Pickups/Application/PickupPreparedNotification.php`

```php
<?php

declare(strict_types=1);

namespace App\Pickups\Application;

use App\Pickups\Domain\PickupId;
use Orbel\Application\Caller;
use Orbel\Notifications\EmailMessage;
use Orbel\Notifications\Notification;
use Orbel\Notifications\SmsMessage;

final readonly class PickupPreparedNotification extends Notification
{
    public function __construct(private PickupQueries $pickups) {}

    public function toEmail(Caller $caller, PickupId $pickupId): EmailMessage
    {
        $recipient = $this->pickups->getRecipient($caller, $pickupId);
        $email = $recipient->collectedAt === null ? $recipient->email : null;

        return new EmailMessage($email, 'Your order is ready', self::text($recipient));
    }

    public function toSms(Caller $caller, PickupId $pickupId): SmsMessage
    {
        $recipient = $this->pickups->getRecipient($caller, $pickupId);
        $phone = $recipient->collectedAt === null ? $recipient->phone->value : null;

        return new SmsMessage($phone, self::text($recipient));
    }

    private static function text(Recipient $recipient): string
    {
        return "Your order waits for you in the locker {$recipient->locker}.";
    }
}
```

## `src/Pickups/Application/Recipient.php`

```php
<?php

declare(strict_types=1);

namespace App\Pickups\Application;

use App\Pickups\Domain\PhoneNumber;
use DateTimeImmutable;
use Orbel\Application\View;

final readonly class Recipient extends View
{
    public function __construct(
        public ?string $email,
        public PhoneNumber $phone,
        public string $locker,
        public ?DateTimeImmutable $collectedAt,
    ) {}
}
```

## `src/Pickups/Application/PickupQueries.php`

```php
<?php

declare(strict_types=1);

namespace App\Pickups\Application;

use App\Pickups\Domain\PickupId;
use Orbel\Application\Caller;

interface PickupQueries
{
    public function getRecipient(Caller $caller, PickupId $pickupId): Recipient;
}
```

## `src/Pickups/Infrastructure/SqlPickupQueries.php`

```php
<?php

declare(strict_types=1);

namespace App\Pickups\Infrastructure;

use App\Pickups\Application\PickupQueries;
use App\Pickups\Application\Recipient;
use App\Pickups\Domain\PickupId;
use Orbel\Application\Caller;
use Orbel\Persistence\Reads;
use Override;

final readonly class SqlPickupQueries implements PickupQueries
{
    public function __construct(private Reads $reads) {}

    #[Override]
    public function getRecipient(Caller $caller, PickupId $pickupId): Recipient
    {
        $sql = 'SELECT u.email, p.phone, p.locker, p.collected_at FROM pickups p '
            . 'LEFT JOIN orders o ON o.id = p.order_id LEFT JOIN users u ON u.id = o.customer_id WHERE p.id = ?';

        return $this->reads->get(Recipient::class, $sql, $pickupId);
    }
}
```

## `src/Pickups/EntryPoints/PickupListeners.php`

```php
<?php

declare(strict_types=1);

use App\Pickups\Application\PickupPreparedNotification;
use Orbel\Jobs\Listen;

Listen::to('PickupPrepared', PickupPreparedNotification::class);
```

## `src/Notifications/Infrastructure/Channels.php`

```php
<?php

declare(strict_types=1);

use App\Notifications\Infrastructure\MtnSms;
use App\Notifications\Infrastructure\OrangeSms;
use App\Notifications\Infrastructure\TwilioSms;
use Orbel\Notifications\Channel;

Channel::sms(TwilioSms::class)->forPrefix('+33');
Channel::sms(OrangeSms::class, MtnSms::class);
```

## `src/Notifications/Infrastructure/OrangeSms.php`

```php
<?php

declare(strict_types=1);

namespace App\Notifications\Infrastructure;

use Orbel\Config\Settings;
use Orbel\Http\Client\Http;
use Orbel\Notifications\SmsMessage;
use Orbel\Notifications\SmsProvider;
use Override;

final readonly class OrangeSms implements SmsProvider
{
    private string $url;

    public function __construct(Settings $settings)
    {
        $this->url = $settings->text('ORANGE_SMS_URL');
    }

    #[Override]
    public function send(SmsMessage $sms): void
    {
        Http::post($this->url, ['to' => $sms->to, 'text' => $sms->text]);
    }
}
```

## `tests/Pickups/EntryPoints/PickupListenersTest.php`

```php
<?php

declare(strict_types=1);

namespace App\Tests\Pickups\EntryPoints;

use App\Pickups\Application\CollectPickup;
use App\Pickups\Application\PreparePickup;
use App\Users\Application\CreateUser;
use Orbel\Http\Client\Http;
use Orbel\Testing\TestProject;
use PHPUnit\Framework\TestCase;

final class PickupListenersTest extends TestCase
{
    private const array PICKUP = ['orderId' => 'order-1', 'locker' => 'A1', 'phone' => '+33612345678'];

    private TestProject $api;

    private string $pickup;

    protected function setUp(): void
    {
        $this->api = new TestProject();
        Http::fake();
        $this->pickup = $this->api->run(PreparePickup::class, ...self::PICKUP)->id->value;
    }

    public function testTheCustomerLearnsWhichLockerHoldsTheOrder(): void
    {
        $this->api->runJobs();

        $sms = Http::sent()[0];
        self::assertSame('https://twilio.example.com', $sms->url);
        self::assertStringContainsString('+33612345678', $sms->body);
        self::assertStringContainsString('the locker A1.', $sms->body);
    }

    /** Without `EMAIL_URL`, an e-mail is shown in the terminal and nothing leaves. */
    public function testTheCustomerReceivesAnEmail(): void
    {
        $ann = $this->api->run(CreateUser::class, email: 'ann@example.com', role: 'team')->id->value;
        $price = ['amount' => 12_00, 'currency' => 'EUR'];
        $book = $this->api->as($ann)->post('/v1/products', ['name' => 'Book', 'price' => $price])->body['id'];
        $lines = [['productId' => $book, 'quantity' => 1]];
        $order = $this->api->as($ann)->post('/v1/orders', ['lines' => $lines])->body['id'];
        $this->api->run(PreparePickup::class, orderId: $order, locker: 'B2', phone: '+33612345678');

        ob_start();
        $this->api->runJobs();
        $shown = (string) ob_get_clean();

        self::assertStringContainsString('ann@example.com', $shown);
        self::assertStringContainsString('the locker B2.', $shown);
    }

    public function testACustomerWhoAlreadyHasTheOrderReceivesNothing(): void
    {
        $this->api->run(CollectPickup::class, pickupId: $this->pickup);

        $this->api->runJobs();

        self::assertSame([], Http::sent());
    }
}
```
