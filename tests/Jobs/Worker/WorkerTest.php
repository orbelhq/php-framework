<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Worker;

use Orbel\Application\Caller;
use Orbel\Jobs\Execution\WorkerSignals;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Worker\Heartbeat;
use Orbel\Jobs\Worker\PlaceShare;
use Orbel\Tests\Jobs\Bakery\BreadId;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadSold;
use Orbel\Tests\Jobs\Bakery\SellBread;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Jobs\Declared;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WorkerTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        Children::leaveTheSignals();
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesTheEventsOfAnAggregateInTheirOrder(string $server): void
    {
        $done = [];
        $workshop = Workshop::selling(
            TestDatabase::withCrates($server),
            static function (Caller $caller, BreadId $bread) use (&$done): void {
                $done[] = "{$caller->id} {$bread->value}";
            },
        );
        $workshop->record('b1', array_map(
            static fn(string $bread): BreadSold => new BreadSold(new BreadId($bread)),
            ['first', 'second', 'third'],
        ));
        [$worker, $heartbeat] = [$workshop->worker(), Workshop::heartbeat()];

        $worked = array_map(static fn(): bool => $worker->workOnce($heartbeat) !== null, range(1, 4));

        self::assertSame(['system first', 'system second', 'system third'], $done);
        self::assertSame([true, true, true, false], $worked);
        self::assertSame([], $workshop->jobs());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testTriesAFailureAgainLater(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $workshop = Workshop::selling($base, static function () use ($base): void {
            $base->transaction->execute('DELETE FROM background_jobs');

            throw new RuntimeException('The oven is cold.');
        });
        $workshop->record('b1');

        $workshop->work();

        $job = $workshop->firstJob();
        self::assertSame([1, 0], [$job->integer('failures'), $job->integer('unfinished_attempts')]);
        self::assertFalse($job->isEmpty('available_at'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testSetsAsideAJobThatStoppedThreeWorkers(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $count = 0;
        $workshop = Workshop::selling($base, static function () use (&$count): void {
            ++$count;
        });
        $workshop->record('b1');
        $base->prepare('UPDATE background_jobs SET attempts = 3, unfinished_attempts = 3');

        $workshop->work();

        self::assertSame(0, $count);
        self::assertTrue($workshop->firstJob()->isEmpty('available_at'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesAJobThatStoppedTwoWorkers(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $workshop = Workshop::selling($base, static function (): void {});
        $workshop->record('b1');
        $base->prepare('UPDATE background_jobs SET attempts = 2, unfinished_attempts = 2');

        $workshop->work();

        self::assertSame([], $workshop->jobs());
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDoesTheJobsOfEachListenerInTurn(string $server): void
    {
        $logs = Reader::ofTheLogs();
        $listeners = Declared::by(static function (): void {
            Listen::to('BreadSold', SellBread::class);
            Listen::to('BreadSold', WrapBread::class)->anyOrder();
        });
        $workshop = new Workshop(TestDatabase::withCrates($server), $listeners, static function (): void {});
        array_map($workshop->record(...), ['b1', 'b2']);
        [$worker, $heartbeat] = [$workshop->worker(), Workshop::heartbeat()];

        array_map(static fn(): bool => $worker->workOnce($heartbeat) !== null, range(1, 4));

        self::assertSame(
            ['SellBread', 'WrapBread', 'SellBread', 'WrapBread'],
            array_column($logs->lines(), 'job.action'),
        );
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testGivesBackTheJobThatItTookDuringTheOrderToStop(string $server): void
    {
        $signals = new WorkerSignals();
        $signals->listen();
        $workshop = Workshop::selling(TestDatabase::withCrates($server), static fn() => self::fail('It began.'));
        $workshop->record('b1');
        posix_kill(posix_getpid(), SIGTERM);

        $workshop->work($signals);

        self::assertSame(0, $workshop->firstJob()->integer('failures'));
        self::assertSame(['SellBread'], $workshop->ready());
    }

    public function testStopsWhenTheSystemAsks(): void
    {
        $logs = Reader::ofTheLogs();
        $workshop = Workshop::selling(
            TestDatabase::withCrates('sqlite:'),
            static function (): void {
                posix_kill(posix_getpid(), SIGTERM);
            },
        );
        $workshop->record('b1');
        $workshop->record('b2');

        $workshop->worker()->run(Workshop::heartbeat());

        self::assertCount(1, $workshop->jobs());
        self::assertSame(['job.done'], array_column($logs->lines(), 'event.name'));
    }

    public function testLeavesAListenerThatDoesAsManyJobsAsItMay(): void
    {
        $workshop = Workshop::sellingWith(
            TestDatabase::withCrates('sqlite:'),
            static fn(Listen $listener): Listen => $listener->concurrency(1),
            static fn() => self::fail('It began.'),
        );
        $workshop->record('b1');
        $workshop->record('b2');
        $workshop->queue()->take($workshop->firstAction()->declared);

        self::assertFalse($workshop->work());
    }

    public function testStopsWhenTheMainProcessIsGone(): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates('sqlite:'), static fn() => self::fail('It began.'));
        $workshop->record('b1');

        $workshop->worker()->run(new Heartbeat(Workshop::folder() . '/place', parent: 1));

        self::assertCount(1, $workshop->jobs());
    }

    public function testLeavesAListenerThatHasItsShareOfThePlaces(): void
    {
        $workshop = Workshop::selling(TestDatabase::withCrates('sqlite:'), static fn() => self::fail('It began.'));
        $workshop->record('b1');
        $share = new PlaceShare(Workshop::folder(), 2);
        $listener = $workshop->firstAction()->declared;
        $work = static fn(): bool => $workshop->work();

        $share->during($listener, static fn(): ?bool => $share->during($listener, $work));

        self::assertSame(0, $workshop->firstJob()->integer('attempts'));
    }

    #[TestWith(['200 seconds', 300])]
    #[TestWith(['1 second', 6])]
    public function testStaysSilentForTheTimeOfAJobAtMost(string $timeout, int $seconds): void
    {
        $promised = 0;
        $choose = static fn(Listen $listener): Listen => $listener->timeout($timeout);
        $sale = static function () use (&$promised): void {
            $promised = (int) file_get_contents(Workshop::folder() . '/place');
        };
        $workshop = Workshop::sellingWith(TestDatabase::withCrates('sqlite:'), $choose, $sale);
        $workshop->record('b1');

        $workshop->work();

        self::assertEqualsWithDelta($seconds, ($promised - hrtime(true)) / 1_000_000_000, 2);
    }

    public function testGoesOnWhenTheDatabaseDoesNotAnswer(): void
    {
        $logs = Reader::ofTheLogs();
        $workshop = Workshop::selling(TestDatabase::unreachable(), static function (): void {});
        $stop = pcntl_fork();

        if ($stop === 0) {
            usleep(300_000);
            posix_kill(posix_getppid(), SIGTERM);
            posix_kill(posix_getpid(), SIGKILL);
        }

        $workshop->worker()->run(Workshop::heartbeat());
        pcntl_waitpid($stop, $status);

        self::assertSame(['exception'], array_column($logs->lines(), 'event.name'));
    }
}
