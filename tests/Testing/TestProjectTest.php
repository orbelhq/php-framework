<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Bookshop\Orders\Application\OrderView;
use Bookshop\Orders\Application\PlaceOrder;
use Bookshop\Orders\Domain\PaymentGateway;
use Market\Orders\Application\OrderView as PaidOrderView;
use Market\Orders\Application\PlaceOrder as PlaceOrderAtTheMarket;
use Orbel\Http\Client\Http;
use Orbel\Http\Client\HttpRequest;
use Orbel\Notifications\EmailMessage;
use Orbel\Testing\TestProject;
use Orbel\Tests\Observability\Reader;
use Override;
use PHPUnit\Framework\TestCase;

final class TestProjectTest extends TestCase
{
    private const string CORE = __DIR__ . '/../..';

    private const array MARKET = [
        'CARD_WEBHOOK_SECRET' => 'whsec_Y2FyZHM=',
        'WALLET_WEBHOOK_SECRET' => 'whsec_d2FsbGV0cw==',
        'BANK_WEBHOOK_SECRET' => 'bank',
        'WEBHOOK_SENDING_KEY' => 'a-key-of-32-characters-at-least-',
    ];

    #[Override]
    protected function setUp(): void
    {
        chdir(__DIR__ . '/Bookshop');
    }

    #[Override]
    protected function tearDown(): void
    {
        chdir(self::CORE);
        array_map(putenv(...), ['ECHO_PUSH_URL', 'EMAIL_URL', 'EMAIL_FROM', ...array_keys(self::MARKET)]);
        Http::stopFaking();
    }

    public function testCallsTheApiAsAPerson(): void
    {
        $api = new TestProject();
        Http::fake();

        $answer = $api->as('ann')->post('/v1/orders', ['title' => 'Emma']);

        self::assertSame([201, '', 'ann', 'Emma'], [
            $answer->status,
            $answer->code,
            $answer->body['buyerId'] ?? null,
            $answer->body['title'] ?? null,
        ]);
    }

    public function testSignsInAPersonForOneRequest(): void
    {
        $api = new TestProject();
        $api->as('ann')->post('/v1/orders');

        $answer = $api->post('/v1/orders');

        self::assertSame([401, 'unauthenticated'], [$answer->status, $answer->code]);
    }

    public function testRunsAnActionOfTheProject(): void
    {
        $api = new TestProject();
        Http::fake();

        $order = $api->run(PlaceOrder::class, title: 'Emma');

        self::assertInstanceOf(OrderView::class, $order);
        self::assertSame('Emma', $order->title);
    }

    public function testPutsAnObjectInThePlaceOfAContract(): void
    {
        $api = new TestProject();
        $api->replace(PaymentGateway::class, new RefusingPaymentGateway());

        $answer = $api->as('ann')->post('/v1/orders', ['title' => 'Emma']);

        self::assertSame([409, 'payment_refused'], [$answer->status, $answer->code]);
    }

    public function testKeepsTheDatabaseWhenAContractIsReplaced(): void
    {
        $api = new TestProject();
        $address = self::placeAnOrder($api);

        $api->replace(PaymentGateway::class, new RefusingPaymentGateway());

        self::assertSame(200, $api->get($address)->status);
    }

    public function testSendsTheVersionThatWasRead(): void
    {
        $api = new TestProject();
        $address = self::placeAnOrder($api);
        $api->as('ann')->patch($address, ['title' => 'Persuasion']);

        $answer = $api->as('ann')->patch($address, ['title' => 'Lady Susan']);

        self::assertSame([200, 'Lady Susan'], [$answer->status, $answer->body['title'] ?? null]);
    }

    public function testDeletesWithTheVersionThatWasRead(): void
    {
        $api = new TestProject();
        $address = self::placeAnOrder($api);

        $answer = $api->as('ann')->delete($address);

        self::assertSame([204, []], [$answer->status, $answer->body]);
        self::assertSame(404, $api->get($address)->status);
    }

    public function testDoesTheJobsThatWait(): void
    {
        $api = new TestProject();
        $address = self::placeAnOrder($api);
        self::assertSame(0, $api->get($address)->body['receiptCount'] ?? null);

        $api->runJobs();

        self::assertSame(1, $api->get($address)->body['receiptCount'] ?? null);
    }

    public function testDoesAScheduleWhenItsTimeComes(): void
    {
        $api = new TestProject();
        $address = self::placeAnOrder($api);
        $api->advanceClock('11 hours');
        $api->runJobs();
        self::assertSame(false, $api->get($address)->body['isArchived'] ?? null);

        $api->advanceClock('1 hour');
        $api->runJobs();

        self::assertSame(true, $api->get($address)->body['isArchived'] ?? null);
    }

    public function testSendsAPushToTheDeviceThatAPersonRegistered(): void
    {
        chdir(self::CORE . '/tests/Witness/newsroom');
        putenv('ECHO_PUSH_URL=https://push.example');
        $api = new TestProject();
        Http::fake();
        $api->as('ada')->post('/v1/devices', ['deviceId' => 'phone']);

        $api->post('/v1/readers/ada/news');
        $api->runJobs();

        self::assertSame(
            ['{"to":"phone","title":"News","text":"Something happened."}'],
            array_map(static fn(HttpRequest $sent): string => $sent->body, Http::sent()),
        );
    }

    public function testDoesEachWebhookThatItsServiceSigned(): void
    {
        $api = self::market();
        $order = $api->run(PlaceOrderAtTheMarket::class);
        self::assertInstanceOf(PaidOrderView::class, $order);
        $api->post("/v1/orders/{$order->id->value}/confirm");
        $payment = ['orderId' => $order->id->value, 'amount' => 5];

        $first = $api->postWebhook('/v1/webhooks/cards', 'payment.succeeded', $payment);
        $api->advanceClock('1 hour');
        $second = $api->postWebhook('/v1/webhooks/cards', 'payment.succeeded', $payment);

        self::assertSame([204, 204], [$first->status, $second->status]);
        self::assertSame(10, $api->get("/v1/orders/{$order->id->value}")->body['paid'] ?? null);
    }

    public function testShowsTheEmailsThatLeft(): void
    {
        chdir(self::CORE . '/tests/Witness/emails');
        putenv('EMAIL_URL=smtps://mail.example.com');
        putenv('EMAIL_FROM=shop@example.com');
        $api = new TestProject();
        $api->post('/v1/invitations', ['email' => 'ann@example.com', 'subject' => 'Dinner', 'text' => 'At eight.']);
        self::assertSame([], $api->sentEmails());

        $api->runJobs();

        self::assertEquals([new EmailMessage('ann@example.com', 'Dinner', 'At eight.')], $api->sentEmails());
    }

    public function testStopsWithTheErrorOfAJob(): void
    {
        $api = new TestProject();
        self::placeAnOrder($api, 'Unreadable');
        Reader::ofTheLogs();

        $this->expectExceptionMessage('This title cannot be printed.');

        $api->runJobs();
    }

    public function testCallsNobodyWithoutAFake(): void
    {
        $api = new TestProject();
        Reader::ofTheLogs();

        $this->expectExceptionMessage('Write Http::fake() first (B4).');

        $api->as('ann')->post('/v1/orders', ['title' => 'Emma']);
    }

    public function testForgetsTheFakeOfTheTestBefore(): void
    {
        Http::fake();
        $api = new TestProject();
        Reader::ofTheLogs();

        $this->expectExceptionMessage('Write Http::fake() first (B4).');

        $api->as('ann')->post('/v1/orders', ['title' => 'Emma']);
    }

    public function testSignsInNobodyWithoutAName(): void
    {
        $api = new TestProject();
        $address = self::placeAnOrder($api);

        $answers = [$api->patch($address, ['title' => 'Persuasion']), $api->delete($address)];

        self::assertSame([401, 401], array_column($answers, 'status'));
    }

    private static function market(): TestProject
    {
        chdir(self::CORE . '/tests/Witness/webhooks');
        array_map(
            static fn(string $name, string $value): bool => putenv("{$name}={$value}"),
            array_keys(self::MARKET),
            self::MARKET,
        );

        return new TestProject();
    }

    private static function placeAnOrder(TestProject $api, string $title = 'Emma'): string
    {
        Http::fake();
        $id = $api->as('ann')->post('/v1/orders', ['title' => $title])->body['id'] ?? null;

        return '/v1/orders/' . (is_string($id) ? $id : '');
    }
}
