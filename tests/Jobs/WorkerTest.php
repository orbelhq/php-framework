<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs;

use Orbel\Application\Caller;
use Orbel\Jobs\Listen;
use Orbel\Jobs\WorkerSignals;
use Orbel\Tests\Jobs\Bakery\BreadId;
use Orbel\Tests\Jobs\Bakery\Domain\Events\BreadSold;
use Orbel\Tests\Jobs\Bakery\SellBread;
use Orbel\Tests\Jobs\Bakery\WrapBread;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WorkerTest extends TestCase
{
    #[Override]
    protected function tearDown(): void
    {
        array_map(static fn(int $signal): bool => pcntl_signal($signal, SIG_DFL), [SIGTERM, SIGINT, SIGALRM]);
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
        $worker = $workshop->worker();

        $worked = [$worker->workOnce(), $worker->workOnce(), $worker->workOnce(), $worker->workOnce()];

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

        $workshop->worker()->workOnce();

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

        $workshop->worker()->workOnce();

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

        $workshop->worker()->workOnce();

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
        $worker = $workshop->worker();

        array_map(static fn(): bool => $worker->workOnce(), range(1, 4));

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

        $workshop->worker($signals)->workOnce();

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

        $workshop->worker()->run();

        self::assertCount(1, $workshop->jobs());
        self::assertSame(['sys_startup', 'job.done', 'sys_shutdown'], array_column($logs->lines(), 'event.name'));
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

        $workshop->worker()->run();
        pcntl_waitpid($stop, $status);

        self::assertSame(
            ['sys_startup', 'exception', 'sys_shutdown'],
            array_column($logs->lines(), 'event.name'),
        );
    }
}
