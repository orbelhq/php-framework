<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Banquet\Invitations\Application\InviteGuest;
use Bookshop\Orders\Application\OrderView;
use Bookshop\Orders\Application\PlaceOrder;
use Bookshop\Orders\Domain\PaymentGateway;
use InvalidArgumentException;
use LogicException;
use Orbel\Cache\CacheStore;
use Orbel\Clock\SystemClock;
use Orbel\Domain\Uuid7;
use Orbel\Http\Client\Http;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;
use Orbel\Notifications\EmailProvider;
use Orbel\Security\UserProvider;
use Orbel\Testing\RunningProject;
use Orbel\Testing\TestClock;
use Orbel\Testing\TestComposition;
use Orbel\Testing\TestMailServer;
use Orbel\Tests\NewProject;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class TestCompositionTest extends TestCase
{
    private const string BOOKSHOP = __DIR__ . '/Bookshop';

    #[Override]
    protected function tearDown(): void
    {
        Http::stopFaking();
    }

    public function testRefusesAnObjectThatIsNotTheContract(): void
    {
        $composition = new TestComposition(self::BOOKSHOP, []);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(TestClock::class . ' is not a ' . PaymentGateway::class);

        $composition->replace(PaymentGateway::class, new TestClock());
    }

    public function testRefusesTwoValuesInTheAddressOfTheDatabaseBeforeItConnects(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('DATABASE_URL holds a space');

        new TestComposition(self::BOOKSHOP, ['DATABASE_URL' => 'mysql://ann:p@127.0.0.1:1/shop secret']);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testFollowsTheClockOfTheTestEverywhere(string $server): void
    {
        $clock = new MovableClock('2020-06-01 01:00:00 +03:00');
        $composition = new TestComposition(self::BOOKSHOP, ['DATABASE_URL' => $server]);
        $project = new RunningProject($composition);
        $composition->replace(ClockInterface::class, $clock);
        Http::fake();
        $placed = $project->run(PlaceOrder::class, ['title' => 'Emma']);
        self::assertInstanceOf(OrderView::class, $placed);

        $clock->moveTo('2020-06-01 03:00:00 +03:00');
        $project->runJobs();

        $order = $project->answer(self::get("/v1/orders/{$placed->id->value}"))->content;
        self::assertStringContainsString('"receiptCount":1,"isArchived":true', $order);
    }

    public function testDoesAScheduleWhenTheTestOnlyMovesTheClock(): void
    {
        $composition = new TestComposition(self::BOOKSHOP, []);
        $project = new RunningProject($composition);

        $composition->advanceClock('12 hours');

        self::assertArchivesAnOrder($project);
    }

    public function testDoesAScheduleWhenTheTestOnlyMovesItsOwnClock(): void
    {
        $clock = new MovableClock('2020-06-01 12:00:00');
        $composition = new TestComposition(self::BOOKSHOP, []);
        $project = new RunningProject($composition);
        $composition->replace(ClockInterface::class, $clock);

        $clock->moveTo('2020-06-02 00:00:00');

        self::assertArchivesAnOrder($project);
    }

    public function testDoesNotMoveTheClockOfTheTest(): void
    {
        $composition = new TestComposition(self::BOOKSHOP, []);
        $composition->replace(ClockInterface::class, new SystemClock());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The test gave its own clock with ->replace(…). Move that one (F23).');

        $composition->advanceClock('1 hour');
    }

    public function testKeepsItsTimeOnceItHasBegun(): void
    {
        $composition = new TestComposition(self::BOOKSHOP, []);
        $project = new RunningProject($composition);
        $project->answer(self::get('/health/live'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The time of this test has begun. Give its clock first, and once (F23).');

        $composition->replace(ClockInterface::class, new SystemClock());
    }

    public function testReplacesAContractOfTheCore(): void
    {
        $composition = new TestComposition(self::BOOKSHOP, []);
        $project = new RunningProject($composition);
        $passwords = new KnownPasswords();
        $composition->replace(UserProvider::class, $passwords);

        $response = $project->answer(self::post('/v1/sessions', '{"name":"ann","newPassword":"blue"}'));

        self::assertSame([201, ['ann' => 'eulb']], [$response->status, $passwords->hashes]);
    }

    public function testReplacesTheCacheOfTheProject(): void
    {
        $composition = new TestComposition(self::BOOKSHOP, ['CACHE_STORE' => 'shelf']);
        $project = new RunningProject($composition);
        $composition->replace(CacheStore::class, new EmptyShelf());

        self::assertSame(204, $project->answer(self::get('/health/live'))->status);
    }

    public function testReplacesSeveralContractsAfterARequest(): void
    {
        $composition = new TestComposition(self::BOOKSHOP, []);
        $project = new RunningProject($composition);
        $passwords = new KnownPasswords();
        $project->answer(self::get('/health/live'));
        $composition->replace(UserProvider::class, $passwords);
        $composition->replace(PaymentGateway::class, new RefusingPaymentGateway());

        $project->answer(self::post('/v1/sessions', '{"name":"ann","newPassword":"blue"}'));

        self::assertSame(['ann' => 'eulb'], $passwords->hashes);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testNeedsNoRedis(string $server): void
    {
        $names = ['SESSION_STORE', 'LOCK_STORE', 'RATE_LIMIT_STORE', 'IDEMPOTENCY_STORE'];
        $given = [...array_fill_keys($names, 'redis'), 'REDIS_URL' => 'redis://127.0.0.1:1', 'DATABASE_URL' => $server];
        $project = new RunningProject(new TestComposition(self::BOOKSHOP, $given));

        self::assertSame(201, $project->answer(self::post('/v1/sessions', '{"name":"ann"}'))->status);
    }

    public function testForgetsTheRequestsOfTheTestBefore(): void
    {
        $given = ['REQUESTS_PER_MINUTE' => '1'];
        $request = self::get('/v1/orders/' . Uuid7::next());
        new RunningProject(new TestComposition(self::BOOKSHOP, $given))->answer($request);

        $answer = new RunningProject(new TestComposition(self::BOOKSHOP, $given))->answer($request);

        self::assertSame(404, $answer->status);
    }

    public function testRefusesAWrongSetting(): void
    {
        $this->expectExceptionMessage('REQUESTS_PER_MINUTE');

        new TestComposition(self::BOOKSHOP, ['REQUESTS_PER_MINUTE' => 'many']);
    }

    public function testRefusesAFolderThatIsNotAProject(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('has no folder src. Start the tests from the folder of the project.');

        new TestComposition(__DIR__, []);
    }

    public function testKeepsTheEmailsWhenATestGivesItsOwnProvider(): void
    {
        $composition = new TestComposition(dirname(__DIR__) . '/Witness/emails', []);
        $project = new RunningProject($composition);
        $composition->replace(EmailProvider::class, new TestMailServer());
        $project->run(InviteGuest::class, ['email' => 'ann@example.com', 'subject' => 'Dinner', 'text' => 'At eight.']);

        $project->runJobs();

        self::assertCount(1, $composition->sentEmails());
    }

    public function testSaysWhereTheEmailsOfACompanyAre(): void
    {
        $channels = '<?php Orbel\Notifications\Channel::email(Orbel\Testing\TestMailServer::class);';
        $folder = NewProject::with('src/Notifications/Infrastructure/Channels.php', $channels);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('a test reads them in Http::sent() (B31).');

        new TestComposition($folder, [])->sentEmails();
    }

    private static function assertArchivesAnOrder(RunningProject $project): void
    {
        Http::fake();
        $placed = $project->run(PlaceOrder::class, ['title' => 'Emma']);
        self::assertInstanceOf(OrderView::class, $placed);
        $project->runJobs();

        $order = $project->answer(self::get("/v1/orders/{$placed->id->value}"))->content;
        self::assertStringContainsString('"isArchived":true', $order);
    }

    private static function get(string $address): Request
    {
        return new Request('GET', $address, [], IncomingBody::of(''));
    }

    private static function post(string $address, string $body): Request
    {
        return new Request('POST', $address, ['content-type' => 'application/json'], IncomingBody::of($body));
    }
}
