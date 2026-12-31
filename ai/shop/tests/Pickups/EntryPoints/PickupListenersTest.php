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
