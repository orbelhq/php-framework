<?php

declare(strict_types=1);

namespace Orbel\Tests\Jobs\Queue;

use Closure;
use Orbel\Clock\SystemClock;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\ServiceUnavailable;
use Orbel\Jobs\Listen;
use Orbel\Jobs\Queue\LateJobs;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Jobs\Workshop;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class LateJobsTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testDiscardsAMessageThatComesTooLate(string $server): void
    {
        $base = TestDatabase::withCrates($server);
        $sales = 0;
        $workshop = Workshop::sellingWith(
            $base,
            static fn(Listen $listener): Listen => $listener->within('1 minute'),
            static function () use (&$sales): void {
                ++$sales;
            },
        );
        $workshop->record('b1');
        $workshop->record('b2');
        $base->prepare(
            "UPDATE background_jobs SET occurred_at = '2020-01-01 00:00:00.000' WHERE aggregate = 'breads b1'",
        );
        $logs = Reader::ofTheLogs();

        $workshop->work();
        $workshop->work();

        self::assertSame([1, []], [$sales, $workshop->jobs()]);
        self::assertContains('notification.expired', array_column($logs->lines(), 'event.name'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLeavesALateMessageToTheWorkerThatTookIt(string $server): void
    {
        $workshop = self::sellingWithinAMinute(TestDatabase::withCrates($server));
        $job = $workshop->take();
        $workshop->base->prepare('UPDATE background_jobs SET attempts = 2');
        $logs = Reader::ofTheLogs();

        self::lateJobs($workshop, new SystemClock())->discard($job);

        self::assertSame(['', 1], [$logs->text(), count($workshop->jobs())]);
    }

    public function testIsUsefulUntilItsLastMillisecond(): void
    {
        $workshop = self::sellingWithinAMinute(TestDatabase::withCrates('sqlite:'));
        $clock = new MovingClock();
        $workshop->base->prepare("UPDATE background_jobs SET occurred_at = '2026-12-29 10:00:00.000'");
        $job = $workshop->take();
        $lateJobs = self::lateJobs($workshop, $clock);
        $declared = $workshop->firstAction()->declared;

        $clock->advance('59999 milliseconds');
        self::assertSame([false, 1], [$lateJobs->has($declared, $job), $lateJobs->millisecondsLeft($declared, $job)]);

        $clock->advance('1 millisecond');
        self::assertTrue($lateJobs->has($declared, $job));
    }

    public function testDiscardsALateMessageThatNeverEndedItsTries(): void
    {
        $workshop = self::sellingWithinAMinute(TestDatabase::withCrates('sqlite:'));
        $workshop->base->prepare(
            "UPDATE background_jobs SET occurred_at = '2020-01-01 00:00:00.000', unfinished_attempts = 3",
        );
        $logs = Reader::ofTheLogs();

        $workshop->work();

        self::assertSame([], $workshop->jobs());
        self::assertSame(['notification.expired'], array_column($logs->lines(), 'event.name'));
    }

    /** Until then, the next messages about the same thing wait for this one (F24). */
    public function testTriesNothingAfterTheEndOfWhatIsUseful(): void
    {
        $workshop = self::sellingWithinAMinute(
            TestDatabase::withCrates('sqlite:'),
            static fn(): never => throw new ServiceUnavailable(
                'Later.',
                new HttpResponse(503, headers: ['retry-after' => '36000']),
            ),
        );

        $workshop->work();

        $job = $workshop->firstJob();
        $wait = $job->time('available_at')->getTimestamp() - $job->time('occurred_at')->getTimestamp();
        self::assertEqualsWithDelta(60, $wait, 2);
    }

    /** @param ?Closure(): void $sale */
    private static function sellingWithinAMinute(TestDatabase $base, ?Closure $sale = null): Workshop
    {
        $workshop = Workshop::sellingWith(
            $base,
            static fn(Listen $listener): Listen => $listener->within('1 minute'),
            $sale ?? static function (): void {},
        );
        $workshop->record('b1');

        return $workshop;
    }

    private static function lateJobs(Workshop $workshop, ClockInterface $clock): LateJobs
    {
        return new LateJobs($workshop->base->transaction, $workshop->queue(), $clock);
    }
}
