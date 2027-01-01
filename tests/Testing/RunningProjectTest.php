<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Bookshop\Orders\Application\OrderView;
use Bookshop\Orders\Application\PlaceOrder;
use Bookshop\Orders\Domain\OrderRepository;
use Bookshop\Orders\Domain\PaymentGateway;
use LogicException;
use Orbel\Cache\CacheStore;
use Orbel\Http\Client\Http;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;
use Orbel\Testing\RunningProject;
use Orbel\Testing\TestComposition;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Printshop\Orders\Application\PlaceOrder as PlaceOrderElsewhere;
use WeakReference;

final class RunningProjectTest extends TestCase
{
    private const string BOOKSHOP = __DIR__ . '/Bookshop';

    #[Override]
    protected function tearDown(): void
    {
        Http::stopFaking();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesTheJobsAndTheSchedulesAtTheTimeOfTheTest(string $server): void
    {
        $composition = new TestComposition(self::BOOKSHOP, ['DATABASE_URL' => $server]);
        $project = new RunningProject($composition);
        Http::fake();
        $placed = $project->run(PlaceOrder::class, ['title' => 'Emma']);
        self::assertInstanceOf(OrderView::class, $placed);

        $composition->advanceClock('12 hours');
        $project->runJobs();

        $order = $project->answer(self::get("/v1/orders/{$placed->id->value}"))->content;
        self::assertStringContainsString('"receiptCount":1,"isArchived":true', $order);
    }

    public function testAnswersWhatIsWrongInAWebhook(): void
    {
        $answer = self::market('whsec_Y2FyZHM=')->receiveWebhook('/v1/webhooks/cards', 'payment.succeeded', []);

        self::assertSame(422, $answer->status);
        self::assertStringContainsString('"orderId"', $answer->content);
    }

    public function testNamesTheSettingOfAWrongSecret(): void
    {
        $this->expectExceptionMessage('CARD_WEBHOOK_SECRET is wrong.');

        self::market('cards')->receiveWebhook('/v1/webhooks/cards', 'payment.succeeded', []);
    }

    public function testFailsWhenAJobHidesACall(): void
    {
        $composition = new TestComposition(self::BOOKSHOP, []);
        $project = new RunningProject($composition);
        Http::fake();
        $project->run(PlaceOrder::class, ['title' => 'Emma']);
        Http::stopFaking();
        $composition->replace(OrderRepository::class, new CallingOrders());

        $this->expectExceptionMessage('Write Http::fake() first (B4).');

        $project->runJobs();
    }

    public function testFailsWhenTheStartHidesACall(): void
    {
        $composition = new TestComposition(self::BOOKSHOP, ['CACHE_STORE' => 'shelf']);
        $project = new RunningProject($composition);
        $composition->replace(CacheStore::class, new CallingShelf());

        $this->expectExceptionMessage('Write Http::fake() first (B4).');

        $project->answer(self::get('/health/live'));
    }

    public function testFailsWhenAnActionHidesACall(): void
    {
        $composition = new TestComposition(self::BOOKSHOP, []);
        $project = new RunningProject($composition);
        $composition->replace(PaymentGateway::class, new ForgivingPaymentGateway());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Write Http::fake() first (B4).');

        $project->run(PlaceOrder::class, ['title' => 'Emma']);
    }

    public function testRefusesTheActionOfAnotherProject(): void
    {
        $project = new RunningProject(new TestComposition(self::BOOKSHOP, []));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            PlaceOrderElsewhere::class . ' is not an action of the project. ' . PlaceOrder::class,
        );

        $project->run(PlaceOrderElsewhere::class, []);
    }

    public function testGivesTheProgramItsTimeBack(): void
    {
        $project = new RunningProject(new TestComposition(self::BOOKSHOP, []));
        set_time_limit(70);

        $project->answer(self::get('/v1/orders/none'));

        self::assertSame('70', ini_get('max_execution_time'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLeavesNothingBehind(string $server): void
    {
        $composition = new TestComposition(self::BOOKSHOP, ['DATABASE_URL' => $server]);
        $project = new RunningProject($composition);
        $project->answer(self::get('/v1/orders/none'));
        $project->runJobs();
        $left = WeakReference::create($composition);

        unset($composition, $project);

        self::assertNull($left->get());
    }

    public function testLeavesNothingBehindARefusedCall(): void
    {
        $composition = new TestComposition(self::BOOKSHOP, []);
        $project = new RunningProject($composition);
        $left = WeakReference::create($composition);

        try {
            $project->run(PlaceOrder::class, ['title' => 'Emma']);
        } catch (LogicException $error) {
            unset($composition, $project, $error);
        }

        gc_collect_cycles();
        self::assertNull($left->get());
    }

    private static function get(string $address): Request
    {
        return new Request('GET', $address, [], IncomingBody::of(''));
    }

    private static function market(string $secret): RunningProject
    {
        return new RunningProject(new TestComposition(dirname(__DIR__) . '/Witness/webhooks', [
            'CARD_WEBHOOK_SECRET' => $secret,
            'WALLET_WEBHOOK_SECRET' => 'whsec_d2FsbGV0cw==',
            'BANK_WEBHOOK_SECRET' => 'bank',
        ]));
    }
}
